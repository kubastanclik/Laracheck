<?php

namespace Phpguard\Laracheck\Support;

use Illuminate\Http\Request;

class RequestSerializer
{
    private const REDACTED = '[redacted]';

    public function __construct(private array $config) {}

    public function serialize(Request $request): array
    {
        $headers = [];
        foreach ($request->headers->all() as $name => $values) {
            $name = strtolower($name);
            $headers[$name] = in_array($name, $this->config['redact_headers'] ?? [], true)
                ? self::REDACTED
                : mb_substr(implode(', ', $values), 0, 1000);
        }

        $data = [
            'method' => $request->getMethod(),
            'url' => $this->url($request),
            'route' => $request->route()?->uri(),
            'route_name' => $request->route()?->getName(),
            'ip' => $request->ip(),
            'headers' => $headers,
        ];

        if ($this->config['capture_request_body'] ?? false) {
            $data['body'] = $this->redact($request->request->all());
        }

        return array_filter($data, fn ($v) => $v !== null);
    }

    public function url(Request $request): string
    {
        $query = $request->query->all();

        return $request->url().($query ? '?'.http_build_query($this->redact($query)) : '');
    }

    public function redact(array $data, int $depth = 0): array
    {
        $fields = array_map('strtolower', $this->config['redact_fields'] ?? []);

        foreach ($data as $key => $value) {
            if (in_array(strtolower((string) $key), $fields, true)) {
                $data[$key] = self::REDACTED;
            } elseif (is_array($value)) {
                $data[$key] = $depth < 5 ? $this->redact($value, $depth + 1) : '[…]';
            } elseif (is_string($value)) {
                $data[$key] = mb_substr($value, 0, 1000);
            } elseif (is_object($value)) {
                $data[$key] = '['.get_class($value).']';
            }
        }

        return $data;
    }
}
