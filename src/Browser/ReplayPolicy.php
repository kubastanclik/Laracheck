<?php

namespace Phpguard\Laracheck\Browser;

use Phpguard\Laracheck\Support\AppSettings;

/**
 * Which sessions are recorded and what is kept. Chosen under Settings (stored for the whole app),
 * with config/.env as the default:
 *  - sampled: LARACHECK_REPLAY_SAMPLE_RATE of sessions in full, the rest keep the last minute before a JS error;
 *  - errors:  every session is recorded; once it ends, the recording is deleted when nothing went wrong,
 *             otherwise only the moments from `before` seconds before to `after` seconds after each error stay.
 */
class ReplayPolicy
{
    public const MODES = ['sampled', 'errors'];

    public static function mode(): string
    {
        $mode = AppSettings::get('replay.mode', config('laracheck.browser.replay.mode', 'sampled'));

        return in_array($mode, self::MODES, true) ? $mode : 'sampled';
    }

    public static function keepsOnlyErrors(): bool
    {
        return self::mode() === 'errors';
    }

    /** Seconds of recording kept before an error. */
    public static function before(): int
    {
        return max(1, (int) AppSettings::get('replay.before', config('laracheck.browser.replay.error_window_before', 30)));
    }

    /** Seconds of recording kept after an error. */
    public static function after(): int
    {
        return max(0, (int) AppSettings::get('replay.after', config('laracheck.browser.replay.error_window_after', 15)));
    }

    /** Full snapshots this often (ms), so a kept window does not have to reach far back for one. */
    public static function checkoutMs(): int
    {
        return min(20_000, max(5_000, self::before() * 1000));
    }
}
