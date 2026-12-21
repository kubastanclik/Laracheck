<?php

namespace Phpguard\Laracheck\Websockets;

use Phpguard\Laracheck\Support\I18n;

/** WebSocket close codes (RFC 6455) and the 4xxx ones of the Pusher protocol, which Reverb speaks too. */
class CloseCodes
{
    /** Closed on purpose: a page that was left or a client that said goodbye. */
    public const NORMAL = [1000, 1001, 1005];

    public static function isAbnormal(?int $code, bool $failed): bool
    {
        return $failed || ($code !== null && ! in_array($code, self::NORMAL, true));
    }

    public static function label(?int $code): string
    {
        return match (true) {
            $code === null => I18n::t('Still open or not reported'),
            $code === 1000 => I18n::t('Closed normally'),
            $code === 1001 => I18n::t('Page left'),
            $code === 1005 => I18n::t('Closed without a status'),
            $code === 1006 => I18n::t('Connection lost'),
            $code === 1008 => I18n::t('Rejected by policy'),
            $code === 1009 => I18n::t('Message too big'),
            $code === 1011 => I18n::t('Server error'),
            $code === 1012 => I18n::t('Server restarting'),
            $code === 1013 => I18n::t('Server overloaded, try again later'),
            $code === 1015 => I18n::t('TLS handshake failed'),
            $code === 4001 => I18n::t('Unknown app key'),
            $code === 4003 => I18n::t('App disabled'),
            $code === 4004 => I18n::t('Over the connection quota'),
            $code === 4009 => I18n::t('Connection unauthorized'),
            $code === 4100 => I18n::t('Over capacity, retrying later'),
            $code === 4201 => I18n::t('No answer to ping'),
            $code === 4202 => I18n::t('Closed after inactivity'),
            $code >= 4000 && $code < 4100 => I18n::t('Server error, no reconnect'),
            $code >= 4100 && $code < 4200 => I18n::t('Server error, reconnecting later'),
            $code >= 4200 && $code < 4300 => I18n::t('Server asked to reconnect'),
            default => I18n::t('Closed with code :code', ['code' => $code]),
        };
    }
}
