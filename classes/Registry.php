<?php

namespace Grav\Plugin\DomainExpiry;

use Grav\Common\Cache;
use Grav\Common\HTTP\Client;

/**
 * Asks a domain's own registry when it expires, over RDAP, the public service that replaced WHOIS.
 */
class Registry
{
    /** The list, kept by IANA, of the registry that answers for each ending. */
    const LIST = 'https://data.iana.org/rdap/dns.json';
    const TIMEOUT = 8;

    /** @var Cache */
    private $cache;

    /** @var array<string, string>|null */
    private $servers;

    public function __construct(Cache $cache)
    {
        $this->cache = $cache;
    }

    /**
     * @param string $name the domain itself, or any name under it
     * @return array{domain: ?string, expires: ?int, note: string} the note is empty, or the reason there is no date:
     *     "unpublished" (the registry keeps it private), "unknown" (no such domain) or "unreachable"
     */
    public function read($name)
    {
        $servers = $this->servers();

        if ($servers === []) {
            return self::nothing('unreachable');
        }

        $labels = explode('.', $name);
        $server = $servers[end($labels)] ?? null;

        if ($server === null) {
            return self::nothing('unpublished');
        }

        $found = self::nothing('unknown');

        // shop.example.co.uk: first co.uk, which is nobody's domain, then example.co.uk. Some registries answer for co.uk
        // too, without a date, so an answer like that is only taken when no longer name has one.
        for ($take = 2; $take <= min(count($labels), 4); $take++) {
            $domain = implode('.', array_slice($labels, -$take));
            $answer = $this->get($server . 'domain/' . $domain);

            if ($answer['status'] === 200 && ($answer['body']['objectClassName'] ?? '') === 'domain') {
                $expires = self::expiry($answer['body']);
                $found = ['domain' => $domain, 'expires' => $expires, 'note' => $expires === null ? 'unpublished' : ''];

                if ($expires !== null) {
                    return $found;
                }
            } elseif (!in_array($answer['status'], [200, 400, 404, 422], true)) {
                return self::nothing('unreachable');
            }
        }

        return $found;
    }

    private static function nothing($note)
    {
        return ['domain' => null, 'expires' => null, 'note' => $note];
    }

    private static function expiry(array $body)
    {
        foreach ((array) ($body['events'] ?? []) as $event) {
            if (is_array($event) && ($event['eventAction'] ?? '') === 'expiration') {
                return strtotime((string) ($event['eventDate'] ?? '')) ?: null;
            }
        }

        return null;
    }

    /** @return array<string, string> each ending and its registry's address; empty when the list cannot be read */
    private function servers()
    {
        if ($this->servers !== null) {
            return $this->servers;
        }

        // Another list is only for tests.
        $list = getenv('DOMAIN_EXPIRY_REGISTRIES') ?: self::LIST;
        $key = 'domain-expiry-' . md5($list);
        $servers = $this->cache->fetch($key);

        if (is_array($servers) && $servers !== []) {
            return $this->servers = $servers;
        }

        $servers = [];

        foreach ((array) ($this->get($list)['body']['services'] ?? []) as $service) {
            $addresses = array_values(array_filter((array) ($service[1] ?? []), 'is_string'));
            $secure = array_values(preg_grep('~^https://~', $addresses));
            $address = $secure[0] ?? $addresses[0] ?? null;

            foreach ($address === null ? [] : (array) ($service[0] ?? []) as $ending) {
                $servers[strtolower((string) $ending)] = rtrim($address, '/') . '/';
            }
        }

        if ($servers !== []) {
            $this->cache->save($key, $servers, 7 * 86400);
        }

        return $this->servers = $servers;
    }

    /** @return array{status: int, body: array} the status is 0 when there was no answer */
    private function get($address)
    {
        try {
            $answer = Client::getClient(['timeout' => self::TIMEOUT, 'max_duration' => 2 * self::TIMEOUT])
                ->request('GET', $address, ['headers' => ['Accept' => 'application/rdap+json, application/json']]);
            $status = $answer->getStatusCode();
            $body = json_decode($answer->getContent(false), true);
        } catch (\Throwable $e) {
            return ['status' => 0, 'body' => []];
        }

        return ['status' => $status, 'body' => is_array($body) ? $body : []];
    }
}
