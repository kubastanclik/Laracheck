<?php

namespace Phpguard\Laracheck\Updates;

use Composer\InstalledVersions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Phpguard\Laracheck\Recorder;
use Throwable;

/**
 * Is there a newer laracheck? Versions come from Packagist (GitHub Releases while the package is not
 * published there), release notes from GitHub Releases. Only the package name is sent; the answer is
 * cached for 12 hours and pages only ever read the cache.
 */
class UpdateChecker
{
    public const PACKAGE = 'kubastanclik/laracheck';

    private const CACHE_KEY = 'laracheck:update-status';

    private const TTL = 43200;

    public function __construct(private ?string $installed = null) {}

    public function current(): string
    {
        if ($this->installed !== null) {
            return $this->installed;
        }

        try {
            if (class_exists(InstalledVersions::class) && InstalledVersions::isInstalled(self::PACKAGE)) {
                return self::normalize((string) InstalledVersions::getPrettyVersion(self::PACKAGE));
            }
        } catch (Throwable) {
            // fall through
        }

        return Recorder::VERSION;
    }

    /** A branch (dev-main, 1.x-dev): there is no version to compare with. */
    public function isDevelopment(): bool
    {
        return ! preg_match('/^\d+\.\d+\.\d+$/', $this->current());
    }

    public function enabled(): bool
    {
        return (bool) config('laracheck.updates.check', true);
    }

    /** Last known status without any network request (null: never checked). */
    public function cached(): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        $data = Cache::get(self::CACHE_KEY);

        return is_array($data) ? $this->describe($data) : null;
    }

    /** Current status; asks Packagist/GitHub when the cache is empty or $refresh is true. */
    public function status(bool $refresh = false): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        if ($refresh) {
            Cache::forget(self::CACHE_KEY);
        }

        $data = Cache::remember(self::CACHE_KEY, self::TTL, fn () => $this->fetch());

        return $this->describe($data);
    }

    private function describe(array $data): array
    {
        $current = $this->current();
        $releases = $data['releases'] ?? [];
        $latest = $data['latest'] ?? null;
        $comparable = ! $this->isDevelopment();

        $newer = array_values(array_filter($releases, fn ($r) => $comparable && version_compare($r['version'], $current, '>')));

        return [
            'current' => $current,
            'development' => ! $comparable,
            'latest' => $latest,
            'outdated' => $latest !== null && $comparable && version_compare($latest, $current, '>'),
            'security' => (bool) array_filter($newer, fn ($r) => $r['security']),
            'newer' => $newer,
            'checked_at' => $data['checked_at'] ?? null,
            'source' => $data['source'] ?? null,
        ];
    }

    private function fetch(): array
    {
        $releases = $this->githubReleases();
        $versions = $this->packagistVersions();
        $source = $versions ? 'packagist' : ($releases ? 'github' : null);
        $versions = $versions ?: array_column($releases, 'version');

        usort($versions, fn ($a, $b) => version_compare($b, $a));
        usort($releases, fn ($a, $b) => version_compare($b['version'], $a['version']));

        return [
            'latest' => $versions[0] ?? null,
            'releases' => array_slice($releases, 0, 20),
            'source' => $source,
            'checked_at' => now()->toIso8601String(),
        ];
    }

    /** @return list<string> stable versions */
    private function packagistVersions(): array
    {
        try {
            $response = Http::timeout(4)->acceptJson()->get('https://repo.packagist.org/p2/'.self::PACKAGE.'.json');
            if (! $response->successful()) {
                return [];
            }

            $versions = array_map(fn ($v) => self::normalize((string) ($v['version'] ?? '')), (array) $response->json('packages.'.self::PACKAGE, []));

            return array_values(array_filter($versions, fn ($v) => preg_match('/^\d+\.\d+\.\d+$/', $v)));
        } catch (Throwable) {
            return [];
        }
    }

    /** @return list<array{version: string, url: string, date: ?string, notes: string, security: bool}> */
    private function githubReleases(): array
    {
        $repository = (string) config('laracheck.updates.repository', 'kubastanclik/Laracheck');
        if (! preg_match('#^[\w.-]+/[\w.-]+$#', $repository)) {
            return [];
        }

        try {
            $response = Http::timeout(4)
                ->withHeaders(['Accept' => 'application/vnd.github+json', 'User-Agent' => 'laracheck-update-check'])
                ->get("https://api.github.com/repos/{$repository}/releases", ['per_page' => 30]);
            if (! $response->successful()) {
                return [];
            }

            $releases = [];
            foreach ((array) $response->json() as $release) {
                $version = self::normalize((string) ($release['tag_name'] ?? ''));
                if (($release['draft'] ?? false) || ($release['prerelease'] ?? false) || ! preg_match('/^\d+\.\d+\.\d+$/', $version)) {
                    continue;
                }
                $notes = mb_substr((string) ($release['body'] ?? ''), 0, 20_000);
                $releases[] = [
                    'version' => $version,
                    'url' => (string) ($release['html_url'] ?? ''),
                    'date' => $release['published_at'] ?? null,
                    'notes' => $notes,
                    // a "Security" heading or a [security] tag in the notes
                    'security' => (bool) preg_match('/^#+\s*security\b|\[security\]/im', $notes),
                ];
            }

            return $releases;
        } catch (Throwable) {
            return [];
        }
    }

    public static function normalize(string $version): string
    {
        return ltrim(trim($version), 'vV');
    }
}
