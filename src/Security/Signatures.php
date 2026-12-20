<?php

namespace Phpguard\Laracheck\Security;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * Known attack payloads in the URL, suspicious headers and uploads, and known tools in the User-Agent.
 * The body is read only where an attack has to live in it (XML for XXE, GraphQL queries); forms are
 * never inspected, they legitimately carry HTML, SQL snippets in a CMS and the like.
 *
 * The patterns are deliberately conservative: a few clear markers of each attack rather than
 * everything a WAF would block, so a normal app does not drown in false alarms.
 */
class Signatures
{
    /**
     * Checked in this order, the first match wins. Targets: uri (decoded path + query), path (decoded
     * path), query (decoded query string), raw_query (query string as sent, before decoding).
     *
     * @var list<array{0: string, 1: string, 2: list<string>}>
     */
    private const RULES = [
        ['cve_exploit', 'uri', [
            '#_ignition/(execute-solution|health-check|scripts)#i',                 // Laravel Ignition CVE-2021-3129
            '#vendor/phpunit/.*eval-stdin\.php#i',                                  // CVE-2017-9841
            '#\?\s*(-|\xad)d\s*(allow_url_include|auto_prepend_file|cgi\.force_redirect)#i', // PHP-CGI CVE-2012-1823 / CVE-2024-4577
            '#class\.module\.classloader#i',                                       // Spring4Shell
            '#(%\{|\$\{)\s*\(\s*\#|\(\#_memberaccess|@java\.lang\.runtime@#i',       // OGNL: Struts, Confluence
            '#\\\\think\\\\(app|container|request)|invokefunction&function=call_user_func#i', // ThinkPHP
            '#/cgi-bin/(\.{1,2}/)*\.\./#',                                          // Apache CVE-2021-41773
            '#/vpns?/\.\./|/tmui/login\.jsp/\.\.;|/remote/fgt_lang\?lang=/\.\./#i', // Citrix, F5, Fortinet
            '#/autodiscover/autodiscover\.json\?@#i',                               // Exchange ProxyShell
            '#routestring=ajax/render/widget_php|element_parents=account/mail#i',   // vBulletin, Drupalgeddon2
        ]],
        ['webshell', 'path', [
            '#(^|/)(c99|c100|r57|wso\d*|b374k|alfa(new|-rex)?|indoxploit|priv8|leafmailer|webshell|shell|cmd|sym(link)?|0byte|tiny)\.(php\d?|phtml|asp|aspx|jsp)$#i',
            '#(^|/)\.well-known/[^/]+\.php\d?$#i',
        ]],
        ['rce', 'uri', [
            '/\$\{\s*(jndi|env|sys|lower|upper|base64)\s*:/i',                    // Log4Shell & friends
            '/\b(php|expect|zip|data)\s*:\/\/(input|filter|stdin|text|\w)/i',
            '/\b(system|shell_exec|passthru|popen|proc_open|assert|eval|base64_decode)\s*\(/i',
            '/(;|&&|\$\(|`)\s*(cat|id|whoami|uname|wget|curl|nc|ncat|bash|sh|ping)\b/i',
            '/\|\s*(id|whoami|uname|wget|curl|nc|ncat|bash|sh)\b/i',
            '/\b(allow_url_include|auto_prepend_file|disable_functions)\b/i',
            '/\b(wget|curl)\s+https?:\/\//i',
        ]],
        ['deserialization', 'uri', [
            '/\b[OC]:\d+:"[\w\\\\]+":\d+:\{/',                                       // PHP objects
            '/\bphar:\/\//i',
            '/\brO0AB[A-Za-z0-9+\/]|\baced0005/',                                      // Java
            '/AAEAAAD\/\/\/\/\/|\$type"\s*:\s*"System\./',                              // .NET
            '/!!python\/(object|name)|!!javax\.script/i',                              // YAML
        ]],
        ['ssti', 'uri', [
            '/\{\{\s*\d+\s*[*+]\s*\d+\s*\}\}|\$\{\s*\d+\s*[*+]\s*\d+\s*\}|#\{\s*\d+\s*[*+]\s*\d+\s*\}|<%=?\s*\d+\s*[*+]\s*\d+\s*%>/',
            '/__class__\s*\.\s*__(mro|base|bases)__|__subclasses__\s*\(|__globals__|__builtins__/i',
            '/\{\{[^}]*\b(config|self|_self|request|lipsum|cycler|joiner|range)\b[^}]*(\.|\[|\|)[^}]*\}\}/i',
            '/\{php\}|\{\{\s*[\'"]?\s*\.\s*(constructor|__proto__)/i',
        ]],
        ['xxe', 'uri', [
            '/<!ENTITY\s+%?\s*\w+\s+(SYSTEM|PUBLIC)\b|<!DOCTYPE[^>]*\[\s*<!ENTITY/i',
        ]],
        ['sqli', 'uri', [
            '/\bunion(\s|\/\*.*?\*\/)+((all|distinct)(\s|\/\*.*?\*\/)+)?select\b/i',
            '/\'\s*(or|and)\s+\'?\w*\'?\s*(=|like)\s*\'?\w*/i',                    // ' or '1'='1
            '/\b(or|and)\s+\d+\s*=\s*\d+\s*(--|#|\/\*|$)/i',                        // or 1=1--
            '/\'\s*(--|#|\/\*|;)/',                                                // '--  ';
            '/\b(sleep|benchmark|pg_sleep)\s*\(\s*\d/i',
            '/\bwaitfor\s+delay\b/i',
            '/\b(information_schema|pg_catalog|sqlite_master|mysql\.user)\b/i',
            '/\b(extractvalue|updatexml|load_file)\s*\(/i',
            '/;\s*(drop|truncate|alter)\s+(table|database)\b/i',
            '/\binto\s+(out|dump)file\b/i',
        ]],
        ['nosqli', 'uri', [
            '/\[\s*\$(ne|eq|gt|gte|lt|lte|in|nin|regex|where|exists|or|and|not|nor|expr|elemMatch)\s*\]/i',
            '/\{\s*"?\$(ne|gt|gte|lt|regex|where|exists|nin|or|expr)"?\s*:/i',
        ]],
        ['ldap_injection', 'uri', [
            '/\*\)\s*\(\s*[|&!]?\s*\(?\s*\w+\s*=\s*\*/',                             // *)(uid=*
            '/\)\s*\(\s*&\s*\)|\(\s*\|\s*\(\s*\w+\s*=\s*\*/',                         // admin)(&)  (|(uid=*
        ]],
        ['path_traversal', 'uri', [
            '/(\.\.[\/\\\\]){2,}|[\/\\\\]\.\.[\/\\\\]/',
            '/\/etc\/(passwd|shadow|hosts|group)\b/i',
            '/\/proc\/self\//i',
            '/\b(boot\.ini|win\.ini)\b|c:\\\\windows/i',
        ]],
        ['file_inclusion', 'query', [
            '/(^|&)(file|page|include|inc|require|path|template|tpl|doc|document|folder|root|pg|style|lang|layout|mod|module|conf|load|read|dir)=\s*(https?|ftps?|smb):\/\/[^&\s]+?(\.(txt|php\d?|phtml|inc|sh|pl|py|jpg|gif)\??|\?)(&|$)/i',
        ]],
        ['ssrf', 'uri', [
            '/169\.254\.169\.254|metadata\.google\.internal|100\.100\.100\.200|\[?fd00:ec2::254/i',
            '/=\s*(gopher|dict|ldap|file|ftp|tftp)\s*:\/\//i',
            '/=\s*https?:\/\/(localhost|127\.\d+\.\d+\.\d+|0\.0\.0\.0|\[::1?\])(?=[:\/?&#]|$)/i',
        ]],
        ['crlf', 'uri', [
            '/[\r\n]+\s*(set-cookie|location|content-type|content-length|refresh|x-[\w-]+|access-control-[\w-]+|bcc|cc|to|from|subject)\s*:/i',
        ]],
        ['xss', 'uri', [
            '/<\s*\/?\s*(script|iframe|svg|object|embed|base|meta)\b/i',
            '/<\s*\w+[^>]*\bon[a-z]{3,}\s*=/i',
            '/\bjavascript\s*:/i',
            '/\b(alert|prompt|confirm)\s*\(\s*[\'"`\d)]/i',
            '/document\s*\.\s*(cookie|domain|location)|window\s*\.\s*location\s*=/i',
            '/\bString\.fromCharCode\b/i',
        ]],
        ['prototype_pollution', 'uri', [
            '/__proto__|constructor\s*(\[\s*[\'"]?\s*prototype|\.\s*prototype)/i',
        ]],
        ['open_redirect', 'query', [
            '/(^|&)(redirect\w*|return\w*|next|url|goto|go|continue|dest\w*|target|to|out|forward|rurl|r|u)=\s*(\/\/|\/\\\\|\\\\\\\\|https?:\/?\\\\|https?:\/\/[^\/?#&]*@|\/\t\/)/i',
        ]],
        ['null_byte', 'uri', [
            '/\x00/',
        ]],
        ['@request', '', []], // header, method, upload and body checks: see self::request()
        ['botnet_probe', 'path', [
            '#(^|/)(hnap1|gponform|boaform|setup\.cgi|tmunblock\.cgi|cgi-bin/luci|shell|apply\.cgi|picsdesc\.xml|ctrlt/devicemanager|soap\.cgi|stalker_portal|geoserver|nacos|druid/index\.html|developmentserver/metadatauploader)(/|$)#i',
            '#(^|/)(manager/html|jmx-console|web-console|invoker/jmxinvokerservlet|actuator(/(env|heapdump|gateway|health))?|jenkins|hudson|solr/admin|owa/auth|ecp|remote/login|mgmt/tm|api/jsonws|console/login)(/|$)#i',
        ]],
        ['cms_probe', 'path', [
            '#(^|/)(wp-admin|wp-login\.php|wp-config|wp-includes|wp-content|wp-json/wp|xmlrpc\.php|wordpress)(/|$|\.)#i',
            '#(^|/)(administrator(/index\.php)?|components/com_\w+|media/system/js|sites/default/files|core/install\.php|downloader|app/etc/local\.xml|typo3|magento_version)(/|$)#i',
        ]],
        ['sensitive_file', 'path', [
            '#(^|/)\.env(\.[\w-]+)?$#i',
            '#(^|/)\.(git|svn|hg|bzr)(/|$)#i',
            '#(^|/)\.(htaccess|htpasswd|ds_store|npmrc|bash_history|aws|ssh|docker|vscode|idea)(/|$)#i',
            '#(^|/)(phpmyadmin|pma|myadmin|adminer)(/|$|\.php)#i',
            '#(^|/)(server-status|server-info|cgi-bin)(/|$)#i',
            '#(^|/)(composer\.(json|lock)|package(-lock)?\.json|yarn\.lock|docker-compose\.ya?ml|dockerfile|web\.config|artisan|storage/logs/[\w.-]+\.log|phpinfo\.php|info\.php)$#i',
            '#\.(sql|bak|old|orig|swp|save|backup|sqlite|db|tar|tgz|tar\.gz|7z|rar)$#i',
            '#(?<!/index)\.(php\d?|phtml|asp|aspx|jsp|cgi)$#i', // a Laravel app only ever runs index.php
        ]],
        ['graphql_introspection', 'uri', [
            '/\b__schema\s*\{|\b__type\s*\(\s*name/',
        ]],
        ['pagination_abuse', 'query', [
            '/(^|&)(per_?page|page_?size|perpage|pagesize|limit|take|max_?results)=\s*(\d{4,}|-\d+)(&|$)/i',
        ]],
        ['session_in_url', 'raw_query', [
            '/(^|&|;)(phpsessid|laravel_session|jsessionid|sessid|aspsessionid\w*)=/i',
        ]],
        ['credentials_in_url', 'raw_query', [
            '/(^|&)(password|passwd|pwd|passphrase|secret|client_secret|api_?key|apikey|api_?token|access_?token|auth_?token|private_?key|aws_secret_access_key)=[^&]+/i',
        ]],
    ];

    private const SCANNERS = '/(sqlmap|nikto|nuclei|acunetix|netsparker|wpscan|joomscan|masscan|zgrab|nmap|dirbuster|gobuster|feroxbuster|ffuf|wfuzz|hydra|burpcollaborator|openvas|nessus|w3af|arachni|commix|fimap|havij|skipfish|whatweb|wafw00f|jaeles|dirsearch|httprobe|xsstrike|zmeu|morfeus|censysinspect)/i';

    private const AUTOMATION = '/(headlesschrome|phantomjs|puppeteer|playwright|selenium|webdriver|scrapy|python-requests|python-urllib|aiohttp|python-httpx|go-http-client|libwww-perl|lwp::|^java\/|okhttp|^curl\/|^wget\/|node-fetch|^axios\/|mechanize|httpclient)/i';

    private const DANGEROUS_UPLOAD = '/\.(php\d?|phtml|pht|phar|pgif|shtml|htaccess|user\.ini|asp|aspx|ashx|jsp|jspx|cgi|pl|py|sh)$|\.(php\d?|phtml|phar|asp|aspx|jsp)\.\w+$|\x00/i';

    /** Every signature, for the tests and the catalog. */
    public const KEYS = ['cve_exploit', 'webshell', 'rce', 'deserialization', 'ssti', 'xxe', 'sqli', 'nosqli', 'ldap_injection',
        'path_traversal', 'file_inclusion', 'ssrf', 'crlf', 'xss', 'prototype_pollution', 'open_redirect', 'null_byte',
        'jwt_none', 'malicious_upload', 'host_header', 'ip_spoofing', 'method_tampering', 'botnet_probe', 'cms_probe',
        'sensitive_file', 'graphql_introspection', 'pagination_abuse', 'session_in_url', 'credentials_in_url', 'scanner', 'automation'];

    public static function match(Request $request): ?string
    {
        return self::inspect($request)['signature'] ?? null;
    }

    /** @return array{signature: string, detail: ?string}|null detail: e.g. the uploaded file's name */
    public static function inspect(Request $request): ?array
    {
        $uri = (string) $request->getRequestUri();
        $rawQuery = (string) parse_url($uri, PHP_URL_QUERY);
        $parts = [
            'path' => self::decode((string) parse_url($uri, PHP_URL_PATH)),
            'query' => self::decode($rawQuery),
            'raw_query' => $rawQuery,
        ];
        $parts['uri'] = $parts['path'].($rawQuery !== '' ? '?'.$parts['query'] : '');
        $parts['path'] = rtrim($parts['path'], '/');

        foreach (self::RULES as [$signature, $target, $patterns]) {
            if ($signature === '@request') {
                if ($found = self::request($request)) {
                    return $found;
                }

                continue;
            }

            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $parts[$target]) === 1) {
                    return ['signature' => $signature, 'detail' => null];
                }
            }
        }

        $agent = trim((string) $request->userAgent());
        if ($agent !== '' && preg_match(self::SCANNERS, $agent) === 1) {
            return ['signature' => 'scanner', 'detail' => null];
        }

        if (config('laracheck.security.detect_automation', true) && ! $request->is('api/*')
            && ($agent === '' || preg_match(self::AUTOMATION, $agent) === 1)) {
            return ['signature' => 'automation', 'detail' => null];
        }

        return null;
    }

    /** Checks on what the URL does not show: method, headers, uploaded files, XML and GraphQL bodies. */
    private static function request(Request $request): ?array
    {
        $found = fn (string $signature, ?string $detail = null) => ['signature' => $signature, 'detail' => $detail];

        if (self::bodyMatches($request)) {
            return $found(str_contains(strtolower($request->path()), 'graphql') ? 'graphql_introspection' : 'xxe');
        }

        if (self::unsignedJwt($request)) {
            return $found('jwt_none');
        }

        foreach (self::files($request->allFiles()) as $file) {
            $name = (string) $file->getClientOriginalName();
            if (preg_match(self::DANGEROUS_UPLOAD, $name) === 1) {
                return $found('malicious_upload', mb_substr(str_replace("\0", '\0', $name), 0, 255));
            }
        }

        if ($host = self::foreignHost($request)) {
            return $found('host_header', $host);
        }

        foreach (['X-Forwarded-For', 'X-Real-IP', 'X-Client-IP', 'X-Originating-IP', 'X-Remote-IP', 'X-Remote-Addr', 'Client-IP', 'X-Cluster-Client-IP'] as $header) {
            $value = $request->headers->get($header);
            $claimed = $value === null ? null : trim(explode(',', $value)[0]);
            if ($claimed !== null && ($claimed === 'localhost' || in_array(trim($claimed, '[]'), ['127.0.0.1', '::1', '0.0.0.0', '0'], true))) {
                return $found('ip_spoofing', $header.': '.mb_substr($value, 0, 100));
            }
        }

        $odd = ['TRACE', 'TRACK', 'CONNECT', 'DEBUG', 'PROPFIND', 'PROPPATCH', 'MKCOL', 'COPY', 'MOVE', 'LOCK', 'UNLOCK'];
        $override = strtoupper((string) ($request->headers->get('X-HTTP-Method-Override') ?? $request->headers->get('X-HTTP-Method') ?? $request->headers->get('X-Method-Override')));
        if (in_array(strtoupper($request->getRealMethod()), $odd, true) || in_array($override, $odd, true)) {
            return $found('method_tampering', $override ?: strtoupper($request->getRealMethod()));
        }

        return null;
    }

    /** XXE in XML bodies, introspection in GraphQL bodies; only small bodies are read. */
    private static function bodyMatches(Request $request): bool
    {
        $type = strtolower((string) $request->headers->get('Content-Type'));
        $graphql = str_contains(strtolower($request->path()), 'graphql');
        if ((! str_contains($type, 'xml') && ! $graphql) || (int) $request->headers->get('Content-Length', '0') > 262144) {
            return false;
        }

        $body = mb_substr((string) $request->getContent(), 0, 262144);

        return $graphql
            ? preg_match('/\b__schema\s*\{|\b__type\s*\(\s*name/', $body) === 1
            : preg_match('/<!ENTITY\s+%?\s*\w+\s+(SYSTEM|PUBLIC)\b|<!DOCTYPE[^>]*\[\s*<!ENTITY/i', $body) === 1;
    }

    private static function unsignedJwt(Request $request): bool
    {
        $candidates = [$request->bearerToken(), $request->query('token'), $request->query('jwt'), $request->query('access_token')];

        foreach ($candidates as $token) {
            if (! is_string($token) || substr_count($token, '.') !== 2 || ! str_starts_with($token, 'eyJ')) {
                continue;
            }

            $header = json_decode((string) base64_decode(strtr(explode('.', $token)[0], '-_', '+/'), true), true);
            if (is_array($header) && is_string($header['alg'] ?? null) && strtolower($header['alg']) === 'none') {
                return true;
            }
        }

        return false;
    }

    /**
     * X-Original-URL / X-Rewrite-URL (access control bypass on some proxies), or a forwarded host that is
     * neither the host the request was sent to nor the host of APP_URL.
     */
    private static function foreignHost(Request $request): ?string
    {
        foreach (['X-Original-URL', 'X-Rewrite-URL'] as $header) {
            if ($request->headers->has($header)) {
                return $header.': '.mb_substr((string) $request->headers->get($header), 0, 100);
            }
        }

        $known = array_filter([
            strtolower((string) parse_url('http://'.$request->server('HTTP_HOST'), PHP_URL_HOST)),
            strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST)),
        ]);
        foreach ((array) config('laracheck.security.allowed_hosts', []) as $host) {
            $known[] = strtolower((string) $host);
        }

        foreach (['X-Forwarded-Host', 'X-Host', 'X-Forwarded-Server', 'X-HTTP-Host-Override'] as $header) {
            $value = $request->headers->get($header);
            if ($value === null || $value === '') {
                continue;
            }
            $host = strtolower((string) parse_url('http://'.trim(explode(',', $value)[0]), PHP_URL_HOST));
            if ($host !== '' && ! in_array($host, $known, true)) {
                return $header.': '.mb_substr($value, 0, 100);
            }
        }

        return null;
    }

    /** @return list<UploadedFile> */
    private static function files(array $files): array
    {
        $out = [];
        array_walk_recursive($files, function ($file) use (&$out) {
            if ($file instanceof UploadedFile) {
                $out[] = $file;
            }
        });

        return $out;
    }

    /** Payloads are often encoded twice (%252e%252e) to get past filters. */
    private static function decode(string $value): string
    {
        $value = mb_substr($value, 0, 8192);
        for ($i = 0; $i < 2; $i++) {
            $decoded = urldecode($value);
            if ($decoded === $value) {
                break;
            }
            $value = $decoded;
        }

        return $value;
    }
}
