<?php

namespace App\Platform\Mail\Application;

/**
 * An SMTP server written as one address: smtp://user:password@host:port.
 *
 * Laravel accepts such a URL in a mailer's config, but lets it replace any part
 * of that config, the transport included: a scheme or a query string can turn
 * the SMTP mailer into one that runs a command. A URL saved through the
 * settings screen is therefore read here, and only the parts that describe an
 * SMTP server come out of it.
 */
class SmtpUrl
{
    public const BOOLEAN_OPTIONS = ['verify_peer', 'auto_tls', 'require_tls'];

    /**
     * @return array<string, mixed>|null the smtp mailer options the URL sets, or null when it is not an SMTP URL
     */
    public static function parse(mixed $url): ?array
    {
        if (! is_string($url)) {
            return null;
        }

        $parts = parse_url(trim($url));

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);

        if (! in_array($scheme, ['smtp', 'smtps'], true)) {
            return null;
        }

        parse_str($parts['query'] ?? '', $query);

        $options = [
            'scheme' => $scheme,
            'host' => rawurldecode($parts['host']),
        ];

        if (isset($parts['port'])) {
            $options['port'] = $parts['port'];
        }

        if (isset($parts['user'])) {
            $options['username'] = rawurldecode($parts['user']);
        }

        if (isset($parts['pass'])) {
            $options['password'] = rawurldecode($parts['pass']);
        }

        foreach (self::BOOLEAN_OPTIONS as $option) {
            if (isset($query[$option]) && is_string($query[$option])) {
                $options[$option] = filter_var($query[$option], FILTER_VALIDATE_BOOL);
            }
        }

        return $options;
    }
}
