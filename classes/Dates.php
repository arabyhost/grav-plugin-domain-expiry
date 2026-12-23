<?php

namespace Grav\Plugin\DomainExpiry;

use Grav\Common\Grav;

/**
 * The addresses to watch, and the dates last read for them (user/data/domain-expiry/dates.json).
 */
class Dates
{
    /** @var Grav */
    private $grav;

    /** @var array{site: ?string, addresses: array, domains: array, warned: array} */
    private $data;

    public function __construct(Grav $grav)
    {
        $this->grav = $grav;
        $file = $this->file();
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $this->data = (is_array($data) ? $data : []) + ['site' => null, 'addresses' => [], 'domains' => [], 'warned' => []];
    }

    private function file()
    {
        return $this->grav['locator']->findResource('user-data://', true, true) . '/domain-expiry/dates.json';
    }

    public function save()
    {
        $file = $this->file();

        if (!is_dir(dirname($file)) && !@mkdir(dirname($file), 0775, true) && !is_dir(dirname($file))) {
            $this->grav['log']->error('domain-expiry: ' . dirname($file) . ' cannot be created');

            return;
        }

        file_put_contents($file, json_encode($this->data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }

    /**
     * Keeps the address the Admin is open on. The scheduler has no address of its own, and needs one when none is set.
     */
    public function remember($host)
    {
        $address = self::address($host);

        if ($address !== null && $address !== $this->data['site']) {
            $this->data['site'] = $address;
            $this->save();
        }
    }

    /** @return string[] what to watch: the addresses in the settings, or this site's own */
    public function addresses()
    {
        $config = $this->grav['config'];
        $set = array_filter(array_map([self::class, 'address'], (array) $config->get('plugins.domain-expiry.addresses', [])));

        if ($set === []) {
            $set = array_filter([self::address($config->get('system.custom_base_url')) ?: $this->data['site']]);
        }

        return array_values(array_unique($set));
    }

    /**
     * "https://Example.org/page" as "example.org", or null for what has no domain: an IP address, "localhost", a name
     * inside a network. Another port than 443 stays: "example.org:8443".
     */
    public static function address($url)
    {
        if (!is_scalar($url) || trim((string) $url) === '') {
            return null;
        }

        $url = trim((string) $url);
        $parts = parse_url(strpos($url, '://') === false ? 'https://' . $url : $url);
        $host = strtolower(rtrim($parts['host'] ?? '', '.'));

        if (function_exists('idn_to_ascii') && preg_match('/[^\x20-\x7e]/', $host)) {
            $host = (string) idn_to_ascii($host, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);
        }

        $label = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';

        if (strlen($host) > 253 || !preg_match("/^(?:$label\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{2,59})$/", $host)) {
            return null;
        }

        if (preg_match('/\.(?:local|localhost|test|example|invalid|internal|intranet|lan|home|corp|onion|arpa)$/', $host)) {
            return null;
        }

        $port = ($parts['scheme'] ?? '') === 'https' ? (int) ($parts['port'] ?? 443) : 443;

        return $port === 443 ? $host : $host . ':' . $port;
    }

    /** "example.org:8443" as "example.org" */
    public static function name($address)
    {
        return explode(':', $address)[0];
    }

    /**
     * What is known about an address. A date is null when there is none, and the note says why ("waiting" before the
     * first reading).
     *
     * @return array{address: string, domain: ?string, domain_expires: ?int, domain_note: string, certificate_expires: ?int, certificate_note: string, checked: int}
     */
    public function of($address)
    {
        $read = $this->data['addresses'][$address] ?? [];
        $domain = $read['domain'] ?? null;
        $registered = $this->data['domains'][$domain ?? self::name($address)] ?? [];

        return [
            'address' => $address,
            'domain' => $domain,
            'domain_expires' => $registered['expires'] ?? null,
            'domain_note' => $registered['note'] ?? 'waiting',
            'certificate_expires' => $read['expires'] ?? null,
            'certificate_note' => $read['note'] ?? 'waiting',
            'checked' => (int) ($read['checked'] ?? 0),
        ];
    }

    /** @return array[] every address, the closest date first */
    public function all()
    {
        $all = array_map([$this, 'of'], $this->addresses());
        usort($all, static function ($a, $b) {
            return self::closest($a) <=> self::closest($b);
        });

        return $all;
    }

    /** @return int the closest date of an address, or the end of time */
    public static function closest(array $known)
    {
        return min($known['domain_expires'] ?? PHP_INT_MAX, $known['certificate_expires'] ?? PHP_INT_MAX);
    }

    /**
     * The days, before a date, on which to write. A certificate has fewer: most renew by themselves a month before.
     *
     * @param string $what "DOMAIN" or "CERTIFICATE"
     * @return int[]
     */
    public function days($what)
    {
        $days = $this->grav['config']->get('plugins.domain-expiry.' . ($what === 'DOMAIN' ? 'days' : 'certificate_days'));

        return array_values(array_filter(array_map('intval', (array) $days)));
    }

    /** @return array<string, array{name: string, what: string, expires: int}> every date known, a domain once, the closest first */
    public function expiring()
    {
        $items = [];

        foreach ($this->addresses() as $address) {
            $known = $this->of($address);

            if ($known['domain_expires'] !== null) {
                $items['domain ' . $known['domain']] = ['name' => $known['domain'], 'what' => 'DOMAIN', 'expires' => $known['domain_expires']];
            }

            if ($known['certificate_expires'] !== null) {
                $items['certificate ' . $address] = ['name' => $address, 'what' => 'CERTIFICATE', 'expires' => $known['certificate_expires']];
            }
        }

        uasort($items, static function ($a, $b) {
            return $a['expires'] <=> $b['expires'];
        });

        return $items;
    }

    /** @param string $what "addresses", "domains" or "warned" */
    public function get($what, $name)
    {
        return $this->data[$what][$name] ?? null;
    }

    public function set($what, $name, array $value)
    {
        $this->data[$what][$name] = $value;
    }

    /** Forgets everything but these names. */
    public function keep($what, array $names)
    {
        $this->data[$what] = array_intersect_key($this->data[$what], array_flip($names));
    }

    /** @return string[] the domains of the addresses, and the names that have none */
    public function domains()
    {
        return array_values(array_unique(array_map(function ($address) {
            return $this->of($address)['domain'] ?? self::name($address);
        }, $this->addresses())));
    }
}
