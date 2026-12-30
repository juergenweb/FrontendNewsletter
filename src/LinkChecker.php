<?php

declare(strict_types=1);

namespace FrontendNewsletter;

/*
 * Opens the links of a newsletter once and reports those that do not work. Without ProcessWire.
 * Only the own website may be in the local network: the check must not reach other internal servers.
 *
 * File name: LinkChecker.php
 */

class LinkChecker
{
    public const OK = 'ok';
    public const INVALID = 'invalid'; // no complete web address, e.g. without https://
    public const UNREACHABLE = 'unreachable'; // no answer, or an address in the local network
    public const REDIRECTS = 'redirects';
    public const UNCHECKED = 'unchecked'; // the time was not sufficient

    protected const PARALLEL = 8;
    protected const TIMEOUT = 8; // seconds per request
    protected const TOTAL = 45; // seconds for all links
    protected const MAX_REDIRECTS = 5;

    /** @param string $ownHost host of the website, with the port if it has one, e.g. www.example.com */
    public function __construct(protected string $ownHost)
    {
    }

    public static function isAvailable(): bool
    {
        return function_exists('curl_multi_init');
    }

    /**
     * @param string[] $urls
     * @return array url => one of the constants or the HTTP status of an error, e.g. '404'
     */
    public function check(array $urls): array
    {
        $end = time() + self::TOTAL;
        $results = [];
        $open = array_combine($urls, $urls); // url => address to open next
        for ($round = 0; $round <= self::MAX_REDIRECTS && $open; $round++) {
            $next = [];
            foreach (array_chunk($open, self::PARALLEL, true) as $chunk) {
                if (time() >= $end) {
                    break 2;
                }
                foreach ($this->request($chunk) as $url => [$result, $redirect]) {
                    $results[$url] = $redirect !== '' ? self::REDIRECTS : $result;
                    if ($redirect !== '') {
                        $next[$url] = $redirect;
                    }
                }
            }
            $open = $next;
        }
        $sorted = [];
        foreach ($urls as $url) {
            $sorted[$url] = $results[$url] ?? self::UNCHECKED;
        }
        return $sorted;
    }

    /**
     * Open some addresses at the same time, without following redirects
     * @param array $addresses url => address
     * @return array url => [result, address of the redirect or '']
     */
    protected function request(array $addresses): array
    {
        $multi = curl_multi_init();
        $handles = $results = [];
        foreach ($addresses as $url => $address) {
            $options = $this->options($address);
            if (is_string($options)) {
                $results[$url] = [$options, ''];
                continue;
            }
            $handles[$url] = curl_init();
            curl_setopt_array($handles[$url], $options);
            curl_multi_add_handle($multi, $handles[$url]);
        }
        do {
            $status = curl_multi_exec($multi, $running);
            if ($running && curl_multi_select($multi, 0.5) === -1) {
                usleep(50000);
            }
        } while ($running && $status === CURLM_OK);
        foreach ($handles as $url => $handle) {
            $code = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            $redirect = $code >= 300 && $code < 400 ? (string)curl_getinfo($handle, CURLINFO_REDIRECT_URL) : '';
            $results[$url] = [match (true) {
                $code === 0 => self::UNREACHABLE,
                $code < 400 => self::OK,
                default => (string)$code,
            }, $redirect];
            curl_multi_remove_handle($multi, $handle);
        }
        curl_multi_close($multi);
        return $results;
    }

    /**
     * @param string $address
     * @return array|string options for cURL, or the result if the address is not opened
     */
    protected function options(string $address): array|string
    {
        $parts = parse_url($address);
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        $host = trim((string)($parts['host'] ?? ''), '[]');
        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            return self::INVALID;
        }
        if (preg_match('/[^\x20-\x7e]/', $host)) {
            $ascii = function_exists('idn_to_ascii') ? (string)idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) : '';
            if ($ascii === '') {
                return self::UNCHECKED;
            }
            $address = preg_replace('/' . preg_quote($host, '/') . '/', $ascii, $address, 1);
            $host = $ascii;
        }
        // letters of other alphabets in the path, spaces
        $address = preg_replace_callback('/[^\x21-\x7e]/', fn(array $match): string => rawurlencode($match[0]), strtok($address, '#'));
        $port = (int)($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        $options = [
            CURLOPT_URL => $address,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => self::TIMEOUT,
            CURLOPT_PROXY => '', // the address was checked for a direct connection
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; link check)',
            CURLOPT_HTTPHEADER => ['Accept: text/html,*/*;q=0.8'],
            CURLOPT_WRITEFUNCTION => fn($handle, string $data): int => 0, // the status is enough: stop before the content
        ];
        if ($this->isOwnHost($host, isset($parts['port']) ? (int)$parts['port'] : null)) {
            // e.g. a development website with its own certificate
            return $options + [CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0];
        }
        $ip = $this->resolve($host);
        if ($ip === '' || !self::isPublicIp($ip) || !in_array($port, [80, 443, 8080, 8443], true)) {
            return self::UNREACHABLE;
        }
        // connect to exactly this address, also if the name server gives another answer now
        return $options + [CURLOPT_RESOLVE => [$host . ':' . $port . ':' . (str_contains($ip, ':') ? '[' . $ip . ']' : $ip)]];
    }

    protected function isOwnHost(string $host, ?int $port): bool
    {
        return strcasecmp($host . ($port ? ':' . $port : ''), $this->ownHost) === 0;
    }

    protected function resolve(string $host): string
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return $host;
        }
        $ips = gethostbynamel($host) ?: array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6');
        // one internal address is enough to refuse the host
        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                return $ip;
            }
        }
        return (string)($ips[0] ?? '');
    }

    public static function isPublicIp(string $ip): bool
    {
        if (str_contains($ip, ':')) { // only global addresses, without those that contain an IPv4 address (6to4, Teredo)
            $bytes = (string)@inet_pton($ip);
            return $bytes !== '' && (ord($bytes[0]) & 0xE0) === 0x20 && !in_array(substr(bin2hex($bytes), 0, 4), ['2002'], true) && !str_starts_with(bin2hex($bytes), '20010000');
        }
        return (bool)filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
            && !preg_match('/^(100\.(6[4-9]|[7-9]\d|1[01]\d|12[0-7])\.|192\.0\.0\.|198\.1[89]\.|2(2[4-9]|3\d)\.)/', $ip);
    }
}
