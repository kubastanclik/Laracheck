<?php

namespace Phpguard\Laracheck\Support;

/** Dashboard sections: the sidebar and the "Pages" group of the command palette. */
class Navigation
{
    /** @return list<array{route: string, label: string, active: string, icon: string, keywords: string, badge?: string}> */
    public static function items(): array
    {
        return [
            ['route' => 'laracheck.overview', 'label' => 'Overview', 'active' => 'laracheck.overview', 'keywords' => 'dashboard home',
                'icon' => 'M3 12h4l3 8 4-16 3 8h4'],
            ['route' => 'laracheck.security', 'label' => 'Suspicious activity', 'active' => 'laracheck.security', 'badge' => 'Beta',
                'keywords' => 'security attacks threats owasp brute force sql injection xss bezpieczeństwo',
                'icon' => 'M12 3l7 3v6c0 4.5-3 7.8-7 9-4-1.2-7-4.5-7-9V6l7-3zM12 8v4m0 3.5h.01'],
            ['route' => 'laracheck.websockets', 'label' => 'WebSockets', 'active' => 'laracheck.websockets', 'badge' => 'Beta',
                'keywords' => 'websocket broadcasting reverb pusher ably echo realtime channels',
                'icon' => 'M5 12.5a10 10 0 0114 0M8.5 16a5 5 0 017 0M2 9a15 15 0 0120 0M12 19.5h.01'],
            ['route' => 'laracheck.migrations', 'label' => 'Migrations', 'active' => 'laracheck.migrations', 'badge' => 'Beta',
                'keywords' => 'database migrate rollback schema deploy pending batch',
                'icon' => 'M4 6c0-1.7 3.6-3 8-3s8 1.3 8 3-3.6 3-8 3-8-1.3-8-3zm0 0v6c0 1.4 2.4 2.5 5.5 2.9M20 6v4M14 17h7m-3-3l3 3-3 3'],
            ['route' => 'laracheck.issues.index', 'label' => 'Issues', 'active' => 'laracheck.issues.*', 'keywords' => 'errors exceptions',
                'icon' => 'M12 9v4m0 4h.01M10.3 3.9L1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z'],
            ['route' => 'laracheck.sessions.index', 'label' => 'Sessions', 'active' => 'laracheck.sessions.*', 'keywords' => 'replay browser frontend recordings users',
                'icon' => 'M15 10l4.6-2.3A1 1 0 0121 8.6v6.8a1 1 0 01-1.4.9L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z'],
            ['route' => 'laracheck.vitals', 'label' => 'Web Vitals', 'active' => 'laracheck.vitals', 'keywords' => 'lcp inp cls core web vitals frontend performance',
                'icon' => 'M12 14l4-4M3.34 19a10 10 0 1117.32 0'],
            ['route' => 'laracheck.releases.index', 'label' => 'Releases', 'active' => 'laracheck.releases.*', 'keywords' => 'deploys versions',
                'icon' => 'M7 7h.01M7 3h5l8.6 8.6a2 2 0 010 2.8l-5.2 5.2a2 2 0 01-2.8 0L4 11V6a3 3 0 013-3z'],
            ['route' => 'laracheck.requests.index', 'label' => 'Requests', 'active' => 'laracheck.requests.*,laracheck.traces.*', 'keywords' => 'routes endpoints performance http',
                'icon' => 'M4 6h16M4 12h16M4 18h10'],
            ['route' => 'laracheck.queries.index', 'label' => 'SQL queries', 'active' => 'laracheck.queries.*', 'keywords' => 'database n+1 slow',
                'icon' => 'M4 6c0-1.7 3.6-3 8-3s8 1.3 8 3-3.6 3-8 3-8-1.3-8-3zm0 0v12c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3'],
            ['route' => 'laracheck.logs', 'label' => 'Logs', 'active' => 'laracheck.logs', 'keywords' => 'log messages warnings',
                'icon' => 'M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01'],
            ['route' => 'laracheck.outgoing', 'label' => 'Outgoing HTTP', 'active' => 'laracheck.outgoing', 'keywords' => 'api external calls',
                'icon' => 'M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 01-1 1H5a1 1 0 01-1-1V7a1 1 0 011-1h5'],
            ['route' => 'laracheck.jobs', 'label' => 'Queues & jobs', 'active' => 'laracheck.jobs', 'keywords' => 'queue worker horizon',
                'icon' => 'M4 7h16M4 12h16M4 17h16M8 7v10'],
            ['route' => 'laracheck.scheduled', 'label' => 'Scheduler', 'active' => 'laracheck.scheduled', 'keywords' => 'cron scheduled tasks',
                'icon' => 'M12 7v5l3 2m6-2a9 9 0 11-18 0 9 9 0 0118 0z'],
            ['route' => 'laracheck.notifications', 'label' => 'Mail & notifications', 'active' => 'laracheck.notifications', 'keywords' => 'email',
                'icon' => 'M4 6h16v12H4zM4 7l8 6 8-6'],
            ['route' => 'laracheck.alerts.index', 'label' => 'Alerts', 'active' => 'laracheck.alerts.*', 'keywords' => 'rules slack discord webhook',
                'icon' => 'M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2a2 2 0 01-.6 1.4L4 17h5m6 0a3 3 0 01-6 0'],
            ['route' => 'laracheck.settings', 'label' => 'Settings', 'active' => 'laracheck.settings', 'keywords' => 'theme language dark mode preferences',
                'icon' => 'M10.3 4.3a1.7 1.7 0 013.4 0 1.7 1.7 0 002.6 1.1 1.7 1.7 0 012.3 2.3 1.7 1.7 0 001.1 2.6 1.7 1.7 0 010 3.4 1.7 1.7 0 00-1.1 2.6 1.7 1.7 0 01-2.3 2.3 1.7 1.7 0 00-2.6 1.1 1.7 1.7 0 01-3.4 0 1.7 1.7 0 00-2.6-1.1 1.7 1.7 0 01-2.3-2.3 1.7 1.7 0 00-1.1-2.6 1.7 1.7 0 010-3.4 1.7 1.7 0 001.1-2.6 1.7 1.7 0 012.3-2.3 1.7 1.7 0 002.6-1.1zM15 12a3 3 0 11-6 0 3 3 0 016 0z'],
        ];
    }

    /** Labels are written here in English; the strings below let the translation check find them. */
    public static function label(array $item): string
    {
        return match ($item['label']) {
            'Overview' => I18n::t('Overview'),
            'Suspicious activity' => I18n::t('Suspicious activity'),
            'WebSockets' => 'WebSockets',
            'Migrations' => I18n::t('Migrations'),
            'Issues' => I18n::t('Issues'),
            'Sessions' => I18n::t('Sessions'),
            'Releases' => I18n::t('Releases'),
            'Web Vitals' => 'Web Vitals',
            'Requests' => I18n::t('Requests'),
            'SQL queries' => I18n::t('SQL queries'),
            'Logs' => I18n::t('Logs'),
            'Outgoing HTTP' => I18n::t('Outgoing HTTP'),
            'Queues & jobs' => I18n::t('Queues & jobs'),
            'Scheduler' => I18n::t('Scheduler'),
            'Mail & notifications' => I18n::t('Mail & notifications'),
            'Alerts' => I18n::t('Alerts'),
            'Settings' => I18n::t('Settings'),
            default => $item['label'],
        };
    }
}
