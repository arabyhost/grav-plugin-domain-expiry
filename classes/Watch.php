<?php

namespace Grav\Plugin\DomainExpiry;

use Grav\Common\Grav;

/**
 * Reads the dates that are due, and writes an email when one is close.
 */
class Watch
{
    /** A date this many days away, or closer, is read every day; a later one every week. */
    const SOON = 60;

    /** @var Grav */
    private $grav;

    /** @var Dates */
    private $dates;

    public function __construct(Grav $grav)
    {
        $this->grav = $grav;
        $this->dates = new Dates($grav);
    }

    public function dates()
    {
        return $this->dates;
    }

    /** Grav's scheduler runs this once a day. */
    public static function scheduled()
    {
        $watch = new self(Grav::instance());
        $watch->read(120);
        $sent = $watch->warn();

        return $sent === [] ? 'Nothing is about to expire.' : 'Email sent about ' . implode(', ', $sent) . '.';
    }

    /**
     * @param int $seconds how long it may take; the rest is read the next time
     * @param bool $all read also what is not due yet
     */
    public function read($seconds, $all = false)
    {
        $end = microtime(true) + $seconds;
        $now = time();
        $registry = new Registry($this->grav['cache']);
        $addresses = $this->dates->addresses();
        $due = array_filter($addresses, function ($address) use ($all, $now) {
            return $all || $this->isDue($this->dates->of($address), $now);
        });

        if ($due === []) {
            return;
        }

        // First the ones never read, then the ones read the longest ago.
        usort($due, function ($a, $b) {
            return $this->dates->of($a)['checked'] <=> $this->dates->of($b)['checked'];
        });
        $done = [];

        foreach ($due as $address) {
            if (microtime(true) > $end) {
                break;
            }

            $name = Dates::name($address);
            $domain = self::under($name, $done);

            if ($domain === null) {
                $known = $this->dates->of($address)['domain'];
                $answer = $registry->read($name);

                // A registry that is down for a day does not erase the date it gave before.
                if ($answer['note'] === 'unreachable' && $known !== null) {
                    $domain = $known;
                } else {
                    $domain = $answer['domain'];
                    $this->dates->set('domains', $domain ?? $name, ['expires' => $answer['expires'], 'note' => $answer['note']]);
                }

                if ($domain !== null) {
                    $done[] = $domain;
                }
            }

            $this->dates->set('addresses', $address, Certificate::read($address) + ['domain' => $domain, 'checked' => $now]);
        }

        $this->dates->keep('addresses', $addresses);
        $this->dates->keep('domains', $this->dates->domains());
        $this->dates->save();
    }

    private function isDue(array $known, $now)
    {
        // 22 hours, so that a daily run that starts a little earlier than yesterday's still reads.
        $every = Dates::closest($known) < $now + self::SOON * 86400 || $known['certificate_expires'] === null ? 22 * 3600 : 7 * 86400;

        return $known['checked'] <= $now - $every;
    }

    /** The domain, of those just read, that a name belongs to. */
    private static function under($name, array $domains)
    {
        foreach ($domains as $domain) {
            if (substr('.' . $name, -strlen($domain) - 1) === '.' . $domain) {
                return $domain;
            }
        }

        return null;
    }

    /**
     * Sends one email about every date that reached one of the chosen days, each day once.
     *
     * @return string[] what the email was about; empty when there was nothing to say, or it could not be sent
     */
    public function warn()
    {
        $expiring = $this->dates->expiring();
        $lines = [];

        foreach ($expiring as $key => $item) {
            $left = Report::days($item['expires']);
            $reached = array_filter($this->dates->days($item['what']), static function ($day) use ($left) {
                return $left <= $day;
            });
            $told = $this->dates->get('warned', $key);
            $stage = $left < 0 ? 0 : ($reached === [] ? null : min($reached));

            if ($stage !== null && ($told === null || $told['expires'] !== $item['expires'] || $stage < $told['stage'])) {
                $lines[$key] = $item + ['stage' => $stage];
            }
        }

        if ($lines === [] || !(new Mail($this->grav))->send($lines)) {
            return [];
        }

        foreach ($lines as $key => $item) {
            $this->dates->set('warned', $key, ['expires' => $item['expires'], 'stage' => $item['stage']]);
        }

        $this->dates->keep('warned', array_keys($expiring));
        $this->dates->save();

        return array_column($lines, 'name');
    }
}
