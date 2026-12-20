<?php

namespace Phpguard\Laracheck\Security;

/** Hosts an app calls out to that deserve a second look: SSRF targets, payment providers, SMS gateways. */
class Hosts
{
    private const METADATA = ['169.254.169.254', 'metadata.google.internal', 'metadata', '100.100.100.200', 'fd00:ec2::254'];

    private const PAYMENT = ['stripe.com', 'braintreegateway.com', 'adyen.com', 'adyenpayments.com', 'paypal.com', 'mollie.com',
        'payu.com', 'payu.pl', 'przelewy24.pl', 'tpay.com', 'checkout.com', 'squareup.com', 'authorize.net', 'paddle.com',
        'lemonsqueezy.com', 'klarna.com', 'razorpay.com', 'worldpay.com', 'paynow.pl', 'imoje.pl', 'hotpay.pl'];

    private const SMS = ['twilio.com', 'nexmo.com', 'vonage.com', 'messagebird.com', 'bird.com', 'smsapi.pl', 'smsapi.com',
        'plivo.com', 'sinch.com', 'infobip.com', 'telnyx.com', 'textmagic.com', 'clickatell.com', 'esendex.com', 'bulksms.com',
        'serwersms.pl', 'justsend.pl', 'smsplanet.pl', 'sms77.io', 'seven.io', 'textlocal.in', 'msg91.com'];

    /** API host of a payment provider (card declines there may be card testing). */
    public static function isPayment(string $host): bool
    {
        return self::under($host, self::PAYMENT);
    }

    /** API host of an SMS gateway (sudden volume there may be SMS pumping). */
    public static function isSms(string $host): bool
    {
        return self::under($host, self::SMS);
    }

    private static function under(string $host, array $domains): bool
    {
        $host = strtolower($host);
        foreach ($domains as $domain) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return true;
            }
        }

        return false;
    }

    /** 'metadata' (cloud credentials endpoint), 'internal' (loopback, private, link-local) or null. */
    public static function classify(string $host): ?string
    {
        $host = strtolower(trim($host, '[]'));

        if (in_array($host, self::METADATA, true)) {
            return 'metadata';
        }

        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.internal')) {
            return 'internal';
        }

        if (filter_var($host, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        // loopback, 0.0.0.0, private and link-local ranges fail the "public address" check
        return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false ? 'internal' : null;
    }
}
