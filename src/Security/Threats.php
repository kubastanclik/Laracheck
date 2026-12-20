<?php

namespace Phpguard\Laracheck\Security;

use Phpguard\Laracheck\Support\I18n;

/**
 * The predefined threats the "Suspicious activity" page looks for, mapped to the OWASP Top 10:2025,
 * the OWASP Automated Threats (OAT) and CWE.
 */
class Threats
{
    /** Catalog groups, in display order. The first ones are OWASP Top 10:2025 categories. */
    public const OWASP = [
        'A01' => 'A01:2025 Broken Access Control',
        'A02' => 'A02:2025 Security Misconfiguration',
        'A05' => 'A05:2025 Injection',
        'A07' => 'A07:2025 Authentication Failures',
        'A08' => 'A08:2025 Software or Data Integrity Failures',
        'A10' => 'A10:2025 Mishandling of Exceptional Conditions',
        'OAT' => 'OWASP Automated Threats',
        'EXPLOIT' => 'Exploits and reconnaissance',
        'INJECTION' => 'Other injection attacks',
        'TAMPERING' => 'Request tampering',
        'ACCOUNT' => 'Accounts and sessions',
        'ABUSE' => 'Abuse and fraud',
    ];

    /** Groups outside the OWASP Top 10. */
    public const BEYOND_TOP_10 = ['EXPLOIT', 'INJECTION', 'TAMPERING', 'ACCOUNT', 'ABUSE'];

    /** Signatures that describe the app or the client rather than an attack: not counted as attacks. */
    public const INFORMATIONAL = ['automation', 'credentials_in_url', 'session_in_url'];

    /** Security event kinds that are attempts against accounts. */
    public const ATTACK_KINDS = ['login_failed', 'lockout', 'otp_failed'];

    /** Signatures whose finding is about a route of the app, not about who sent the request. */
    public const PER_ROUTE = ['credentials_in_url', 'session_in_url'];

    public static function category(string $key): string
    {
        return match ($key) {
            'EXPLOIT' => I18n::t('Exploits and reconnaissance'),
            'INJECTION' => I18n::t('Other injection attacks'),
            'TAMPERING' => I18n::t('Request tampering'),
            'ACCOUNT' => I18n::t('Accounts and sessions'),
            'ABUSE' => I18n::t('Abuse and fraud'),
            default => self::OWASP[$key] ?? $key,
        };
    }

    /**
     * @return array<string, array{title: string, description: string, owasp: string, ref: string, severity: string}>
     */
    public static function all(): array
    {
        return [
            'sqli' => [
                'title' => I18n::t('SQL injection attempts'),
                'description' => I18n::t('SQL fragments in the URL: UNION SELECT, \' OR 1=1, SLEEP(), information_schema…'),
                'owasp' => 'A05', 'ref' => 'CWE-89', 'severity' => 'high',
            ],
            'sql_errors' => [
                'title' => I18n::t('SQL syntax errors'),
                'description' => I18n::t('Queries that failed with a syntax error: user input may reach SQL unescaped.'),
                'owasp' => 'A05', 'ref' => 'CWE-89', 'severity' => 'high',
            ],
            'rce' => [
                'title' => I18n::t('Command and code injection'),
                'description' => I18n::t('Shell commands, PHP wrappers (php://, phar://), eval(), Log4Shell ${jndi:…} in the URL.'),
                'owasp' => 'A05', 'ref' => 'CWE-78, CWE-94', 'severity' => 'high',
            ],
            'xss' => [
                'title' => I18n::t('Cross-site scripting attempts'),
                'description' => I18n::t('<script>, event handlers (onerror=), javascript: URLs, document.cookie in the URL.'),
                'owasp' => 'A05', 'ref' => 'CWE-79', 'severity' => 'medium',
            ],
            'path_traversal' => [
                'title' => I18n::t('Path traversal'),
                'description' => I18n::t('../ sequences and system files (/etc/passwd, /proc/self) in the URL.'),
                'owasp' => 'A01', 'ref' => 'CWE-22', 'severity' => 'high',
            ],
            'ssrf' => [
                'title' => I18n::t('Server-side request forgery'),
                'description' => I18n::t('Cloud metadata and internal addresses in URL parameters, and outgoing HTTP calls the app made to them.'),
                'owasp' => 'A01', 'ref' => 'CWE-918', 'severity' => 'high',
            ],
            'access_denied' => [
                'title' => I18n::t('Access control probing'),
                'description' => I18n::t('Many 401/403 responses for one IP address: someone trying resources they may not open (IDOR, privilege escalation).'),
                'owasp' => 'A01', 'ref' => 'CWE-284, CWE-639', 'severity' => 'medium',
            ],
            'csrf' => [
                'title' => I18n::t('CSRF token failures'),
                'description' => I18n::t('Many 419 responses for one IP address: forms posted without a valid CSRF token.'),
                'owasp' => 'A01', 'ref' => 'CWE-352', 'severity' => 'low',
            ],
            'brute_force' => [
                'title' => I18n::t('Password brute force'),
                'description' => I18n::t('Many failed logins from one IP address.'),
                'owasp' => 'A07', 'ref' => 'OAT-007, CWE-307', 'severity' => 'high',
            ],
            'credential_stuffing' => [
                'title' => I18n::t('Credential stuffing'),
                'description' => I18n::t('One IP address failing to log in to many different accounts (leaked passwords tried in bulk).'),
                'owasp' => 'A07', 'ref' => 'OAT-008', 'severity' => 'high',
            ],
            'account_targeted' => [
                'title' => I18n::t('Targeted account'),
                'description' => I18n::t('Many failed logins to one account, possibly from many IP addresses (password spraying).'),
                'owasp' => 'A07', 'ref' => 'CWE-307', 'severity' => 'medium',
            ],
            'lockout' => [
                'title' => I18n::t('Login lockouts'),
                'description' => I18n::t('Laravel\'s login throttling locked someone out after too many attempts.'),
                'owasp' => 'A07', 'ref' => 'CWE-307', 'severity' => 'medium',
            ],
            'tampering' => [
                'title' => I18n::t('Tampered payloads'),
                'description' => I18n::t('Encrypted cookies or payloads whose MAC is invalid, broken URL signatures.'),
                'owasp' => 'A08', 'ref' => 'CWE-345', 'severity' => 'medium',
            ],
            'sensitive_file' => [
                'title' => I18n::t('Sensitive file probing'),
                'description' => I18n::t('Requests for .env, .git, backups, composer.json, phpMyAdmin, WordPress or PHPUnit paths. Critical when one was served.'),
                'owasp' => 'A02', 'ref' => 'OAT-014, CWE-538', 'severity' => 'medium',
            ],
            'scanner' => [
                'title' => I18n::t('Vulnerability scanners'),
                'description' => I18n::t('Requests from known attack tools: sqlmap, Nikto, Nuclei, WPScan, Gobuster, ffuf…'),
                'owasp' => 'OAT', 'ref' => 'OAT-014', 'severity' => 'medium',
            ],
            'enumeration' => [
                'title' => I18n::t('Forced browsing'),
                'description' => I18n::t('Many 404 responses for one IP address: guessing URLs to map the app.'),
                'owasp' => 'OAT', 'ref' => 'OAT-018, CWE-425', 'severity' => 'low',
            ],
            'rate_limited' => [
                'title' => I18n::t('Rate limits hit'),
                'description' => I18n::t('Many 429 responses for one IP address: automated traffic (scraping, abuse of an API).'),
                'owasp' => 'OAT', 'ref' => 'OAT-011, OAT-015', 'severity' => 'low',
            ],

            // ——— beyond the OWASP Top 10 ———

            'cve_exploit' => [
                'title' => I18n::t('Known CVE exploits'),
                'description' => I18n::t('Ready-made exploits: Laravel Ignition (CVE-2021-3129), PHPUnit eval-stdin (CVE-2017-9841), PHP-CGI (CVE-2024-4577), Struts/Confluence OGNL, Spring4Shell, ThinkPHP, Citrix, F5, Exchange.'),
                'owasp' => 'EXPLOIT', 'ref' => 'CVE', 'severity' => 'high',
            ],
            'webshell' => [
                'title' => I18n::t('Web shell access'),
                'description' => I18n::t('Requests for well-known backdoor scripts (c99.php, r57.php, wso.php, alfa.php…). Critical when one answered.'),
                'owasp' => 'EXPLOIT', 'ref' => 'CWE-506', 'severity' => 'high',
            ],
            'botnet_probe' => [
                'title' => I18n::t('Botnet and infrastructure probes'),
                'description' => I18n::t('Paths of routers, IoT devices and servers (HNAP1, GponForm, boaform, Tomcat manager, Spring actuator, Jenkins…): Mirai-style botnets looking for victims.'),
                'owasp' => 'EXPLOIT', 'ref' => 'OAT-014', 'severity' => 'low',
            ],
            'cms_probe' => [
                'title' => I18n::t('CMS probing'),
                'description' => I18n::t('WordPress, Joomla, Drupal or Magento paths on a Laravel app: bots trying plugin exploits.'),
                'owasp' => 'EXPLOIT', 'ref' => 'OAT-014', 'severity' => 'low',
            ],
            'graphql_introspection' => [
                'title' => I18n::t('GraphQL introspection'),
                'description' => I18n::t('__schema / __type queries that download the whole API schema.'),
                'owasp' => 'EXPLOIT', 'ref' => 'CWE-200', 'severity' => 'low',
            ],
            'ssti' => [
                'title' => I18n::t('Template injection'),
                'description' => I18n::t('{{7*7}}, ${7*7}, __class__.__mro__ and similar: testing whether input is rendered as a template.'),
                'owasp' => 'INJECTION', 'ref' => 'CWE-1336', 'severity' => 'high',
            ],
            'xxe' => [
                'title' => I18n::t('XML external entities'),
                'description' => I18n::t('<!ENTITY … SYSTEM> in the URL or an XML body: reading server files through the XML parser.'),
                'owasp' => 'INJECTION', 'ref' => 'CWE-611', 'severity' => 'high',
            ],
            'nosqli' => [
                'title' => I18n::t('NoSQL injection'),
                'description' => I18n::t('MongoDB operators in parameters: [$ne], [$gt], [$regex], $where.'),
                'owasp' => 'INJECTION', 'ref' => 'CWE-943', 'severity' => 'high',
            ],
            'ldap_injection' => [
                'title' => I18n::t('LDAP injection'),
                'description' => I18n::t('LDAP filter fragments such as *)(uid=*) or )(|( in the URL.'),
                'owasp' => 'INJECTION', 'ref' => 'CWE-90', 'severity' => 'medium',
            ],
            'crlf' => [
                'title' => I18n::t('CRLF and header injection'),
                'description' => I18n::t('Line breaks followed by a header (Set-Cookie:, Location:, Bcc:) in the URL: response splitting, mail header injection.'),
                'owasp' => 'INJECTION', 'ref' => 'CWE-93, CWE-113', 'severity' => 'medium',
            ],
            'deserialization' => [
                'title' => I18n::t('Insecure deserialization'),
                'description' => I18n::t('Serialized PHP objects (O:8:"…"), Java (rO0AB) or .NET payloads in the URL: gadget-chain attacks.'),
                'owasp' => 'INJECTION', 'ref' => 'CWE-502', 'severity' => 'high',
            ],
            'prototype_pollution' => [
                'title' => I18n::t('Prototype pollution'),
                'description' => I18n::t('__proto__ or constructor[prototype] in parameters, aimed at JavaScript on the page or in Node services.'),
                'owasp' => 'INJECTION', 'ref' => 'CWE-1321', 'severity' => 'medium',
            ],
            'file_inclusion' => [
                'title' => I18n::t('Remote file inclusion'),
                'description' => I18n::t('Parameters such as file=, page=, include= pointing to a script on another server.'),
                'owasp' => 'INJECTION', 'ref' => 'CWE-98', 'severity' => 'high',
            ],
            'null_byte' => [
                'title' => I18n::t('Null byte injection'),
                'description' => I18n::t('%00 in the URL: cutting off file extensions and validation.'),
                'owasp' => 'INJECTION', 'ref' => 'CWE-158', 'severity' => 'medium',
            ],
            'open_redirect' => [
                'title' => I18n::t('Open redirect attempts'),
                'description' => I18n::t('redirect=, next=, return= pointing to //other-site, /\\other-site or user@host: phishing through your domain.'),
                'owasp' => 'TAMPERING', 'ref' => 'CWE-601', 'severity' => 'medium',
            ],
            'host_header' => [
                'title' => I18n::t('Host header poisoning'),
                'description' => I18n::t('X-Forwarded-Host or X-Original-URL with another host: poisoned password reset links and caches.'),
                'owasp' => 'TAMPERING', 'ref' => 'CWE-644', 'severity' => 'medium',
            ],
            'ip_spoofing' => [
                'title' => I18n::t('IP address spoofing'),
                'description' => I18n::t('X-Forwarded-For, X-Client-IP or X-Originating-IP claiming 127.0.0.1: bypassing IP allow lists and rate limits.'),
                'owasp' => 'TAMPERING', 'ref' => 'CWE-290, CWE-348', 'severity' => 'medium',
            ],
            'method_tampering' => [
                'title' => I18n::t('HTTP method tampering'),
                'description' => I18n::t('TRACE, TRACK, CONNECT, WebDAV methods or method-override headers asking for them.'),
                'owasp' => 'TAMPERING', 'ref' => 'CWE-650', 'severity' => 'low',
            ],
            'jwt_none' => [
                'title' => I18n::t('Forged JWT (alg: none)'),
                'description' => I18n::t('JSON Web Tokens without a signature: an attempt to pass any claims as valid.'),
                'owasp' => 'TAMPERING', 'ref' => 'CWE-347', 'severity' => 'high',
            ],
            'malicious_upload' => [
                'title' => I18n::t('Malicious file uploads'),
                'description' => I18n::t('Uploaded files named .php, .phtml, .phar, .htaccess or with a double extension (avatar.php.jpg).'),
                'owasp' => 'TAMPERING', 'ref' => 'CWE-434', 'severity' => 'high',
            ],
            'session_in_url' => [
                'title' => I18n::t('Session ID in the URL'),
                'description' => I18n::t('PHPSESSID, laravel_session or jsessionid in a link: the session leaks through logs and the Referer header.'),
                'owasp' => 'TAMPERING', 'ref' => 'CWE-384, CWE-598', 'severity' => 'medium',
            ],
            'credentials_in_url' => [
                'title' => I18n::t('Credentials in the URL'),
                'description' => I18n::t('password=, api_key=, access_token=, client_secret= in the query string: secrets end up in logs and browser history. Shown per route.'),
                'owasp' => 'TAMPERING', 'ref' => 'CWE-598', 'severity' => 'medium',
            ],
            'account_takeover' => [
                'title' => I18n::t('Account takeover'),
                'description' => I18n::t('A successful login from an IP address right after many failed ones: the brute force may have worked.'),
                'owasp' => 'ACCOUNT', 'ref' => 'OAT-007, CWE-307', 'severity' => 'critical',
            ],
            'otp_brute_force' => [
                'title' => I18n::t('Two-factor code guessing'),
                'description' => I18n::t('Many wrong 2FA codes (Laravel Fortify) for one account or IP address.'),
                'owasp' => 'ACCOUNT', 'ref' => 'CWE-307', 'severity' => 'high',
            ],
            'registration_spam' => [
                'title' => I18n::t('Fake account creation'),
                'description' => I18n::t('Many registrations from one IP address.'),
                'owasp' => 'ACCOUNT', 'ref' => 'OAT-019', 'severity' => 'medium',
            ],
            'password_reset_abuse' => [
                'title' => I18n::t('Password reset abuse'),
                'description' => I18n::t('Many reset links requested from one IP address or for one account: mail bombing or account enumeration.'),
                'owasp' => 'ACCOUNT', 'ref' => 'CWE-640', 'severity' => 'medium',
            ],
            'account_sharing' => [
                'title' => I18n::t('Account used from many IP addresses'),
                'description' => I18n::t('One logged-in user making requests from many IP addresses within 24 hours: a shared or stolen account, or a stolen session.'),
                'owasp' => 'ACCOUNT', 'ref' => 'CWE-613', 'severity' => 'low',
            ],
            'card_testing' => [
                'title' => I18n::t('Card testing'),
                'description' => I18n::t('Many declined payments at the payment provider (Stripe, PayPal, Adyen, PayU, Przelewy24…): stolen cards being checked.'),
                'owasp' => 'ABUSE', 'ref' => 'OAT-001', 'severity' => 'high',
            ],
            'sms_pumping' => [
                'title' => I18n::t('SMS pumping'),
                'description' => I18n::t('Calls to SMS providers (Twilio, Vonage, SMSAPI…) at least 3× more than in the previous period: toll fraud on your bill.'),
                'owasp' => 'ABUSE', 'ref' => 'OAT-021', 'severity' => 'high',
            ],
            'mail_flood' => [
                'title' => I18n::t('Mail flood'),
                'description' => I18n::t('One mail or notification sent at least 3× more often than in the previous period: abuse of a contact form or invitation.'),
                'owasp' => 'ABUSE', 'ref' => 'OAT-021', 'severity' => 'medium',
            ],
            'request_flood' => [
                'title' => I18n::t('Request flood'),
                'description' => I18n::t('One IP address sending hundreds of requests a minute (last 24 hours): application-level DoS or aggressive scraping.'),
                'owasp' => 'ABUSE', 'ref' => 'OAT-015, CWE-770', 'severity' => 'medium',
            ],
            'id_enumeration' => [
                'title' => I18n::t('Object enumeration'),
                'description' => I18n::t('One IP address walking through many IDs of the same route (/orders/1, /orders/2…): scraping or hunting for IDOR.'),
                'owasp' => 'ABUSE', 'ref' => 'OAT-011, CWE-639', 'severity' => 'medium',
            ],
            'pagination_abuse' => [
                'title' => I18n::t('Oversized page requests'),
                'description' => I18n::t('per_page=, limit=, take= of 1000 or more, or negative: dumping data or exhausting the database.'),
                'owasp' => 'ABUSE', 'ref' => 'CWE-770', 'severity' => 'low',
            ],
            'automation' => [
                'title' => I18n::t('Scripted clients and headless browsers'),
                'description' => I18n::t('Lots of requests with no User-Agent or from curl, python-requests, Go, Scrapy, headless Chrome, Selenium (not on api/ routes).'),
                'owasp' => 'ABUSE', 'ref' => 'OAT-011, OAT-020', 'severity' => 'low',
            ],
            'error_fuzzing' => [
                'title' => I18n::t('Fuzzing for errors'),
                'description' => I18n::t('One IP address triggering many 5xx responses: probing for inputs that crash the app.'),
                'owasp' => 'A10', 'ref' => 'CWE-20, CWE-755', 'severity' => 'medium',
            ],
        ];
    }

    public static function severityRank(string $severity): int
    {
        return ['critical' => 0, 'high' => 1, 'medium' => 2, 'low' => 3][$severity] ?? 4;
    }

    /** Catalog entries grouped in the order of OWASP. @return array<string, array<string, array>> */
    public static function grouped(): array
    {
        $groups = array_fill_keys(array_keys(self::OWASP), []);
        foreach (self::all() as $key => $threat) {
            $groups[$threat['owasp']][$key] = $threat;
        }

        return array_filter($groups);
    }

    public static function severityLabel(string $severity): string
    {
        return match ($severity) {
            'critical' => I18n::t('Critical'),
            'high' => I18n::t('High'),
            'medium' => I18n::t('Medium'),
            default => I18n::t('Low'),
        };
    }
}
