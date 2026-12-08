<?php

namespace App\Services\Calendar;

use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Support\Facades\Http;

/**
 * Downloads a calendar from the private iCalendar (.ics) address a person linked. The address is typed in by a user
 * and fetched by the server, so only public HTTPS hosts are reached: every address and redirect is resolved first,
 * private, loopback and link-local networks are refused, and the connection is pinned to the checked address.
 */
class CalendarFeed
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    private const MAX_REDIRECTS = 3;

    /** webcal:// links, as calendar apps share them, are the same address over HTTPS. */
    public static function normalise(string $url): string
    {
        $url = trim($url);

        return preg_match('~^webcals?://~i', $url) ? 'https://'.preg_replace('~^webcals?://~i', '', $url) : $url;
    }

    public function fetch(string $url): string
    {
        $url = self::normalise($url);
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            [$host, $port, $address] = $this->target($url);
            try {
                $response = Http::connectTimeout(5)->timeout(20)
                    ->withHeaders(['Accept' => 'text/calendar, */*;q=0.5', 'User-Agent' => 'WorkflowCraft calendar import'])
                    ->withOptions(['allow_redirects' => false, 'stream' => true, 'curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$address}"]]])
                    ->get($url);
            } catch (\Throwable) {
                throw new CalendarException('The calendar address could not be reached. Check the link and try again.');
            }
            if ($response->redirect()) {
                $location = (string) $response->header('Location');
                if ($location === '') {
                    break;
                }
                $url = (string) UriResolver::resolve(new Uri($url), new Uri($location));

                continue;
            }
            if (! $response->successful()) {
                throw new CalendarException("The calendar address answered with error {$response->status()}. Check the link is the private iCal (.ics) address.");
            }

            return $this->read($response);
        }

        throw new CalendarException('The calendar address redirected too many times.');
    }

    /** @return array{0: string, 1: int, 2: string} the host, port and the checked public address to connect to */
    private function target(string $url): array
    {
        $parts = parse_url($url);
        if (! $parts || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new CalendarException('Use the calendar’s https:// or webcal:// address.');
        }
        $host = strtolower(trim($parts['host'], '[]'));
        $port = (int) ($parts['port'] ?? 443);
        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->lookup($host);
        if ($addresses === []) {
            throw new CalendarException("The calendar host {$host} could not be found.");
        }
        foreach ($addresses as $address) {
            if (! self::isPublic($address)) {
                throw new CalendarException('That calendar address points to a private network, which WorkflowCraft does not connect to.');
            }
        }

        return [$host, $port, str_contains($addresses[0], ':') ? '['.$addresses[0].']' : $addresses[0]];
    }

    /** @return list<string> */
    protected function lookup(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        return array_values(array_unique(array_filter(array_map(fn ($record) => $record['ip'] ?? $record['ipv6'] ?? null, $records))));
    }

    public static function isPublic(string $address): bool
    {
        if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        // Shared address space (100.64.0.0/10) and IPv4 written inside IPv6 are not covered by the filter above.
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $long = ip2long($address);

            return ($long & 0xFFC00000) !== (ip2long('100.64.0.0') & 0xFFC00000);
        }

        return ! preg_match('/^(::ffff:|64:ff9b::|2002:)/i', $address);
    }

    private function read($response): string
    {
        $stream = $response->toPsrResponse()->getBody();
        if ($stream->isSeekable()) {
            $stream->rewind();
        }
        $body = '';
        while (! $stream->eof()) {
            $body .= $stream->read(65536);
            if (strlen($body) > self::MAX_BYTES) {
                throw new CalendarException('The calendar is larger than 5 MB. Link a calendar with less history.');
            }
        }
        if (! str_contains(substr($body, 0, 4096), 'BEGIN:VCALENDAR')) {
            throw new CalendarException('That address did not return a calendar. Use the private iCal (.ics) address.');
        }

        return $body;
    }
}
