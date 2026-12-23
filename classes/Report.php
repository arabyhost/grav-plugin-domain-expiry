<?php

namespace Grav\Plugin\DomainExpiry;

use Grav\Common\Grav;

/**
 * The dates, as they are shown in Tools > Reports.
 */
class Report
{
    /** @var array[] */
    private $all;

    /** @var array|null the date to look at first: one that is close, or else the closest of all */
    private $first;

    /** @var bool */
    private $close = false;

    /** @var Text */
    private $text;

    public function __construct(Grav $grav, Dates $dates)
    {
        $this->all = $dates->all();
        $this->text = new Text($grav, $grav['user']->language ?? null);
        $expiring = $dates->expiring();
        $this->first = reset($expiring) ?: null;

        foreach ($expiring as $item) {
            if (self::days($item['expires']) <= max($dates->days($item['what']) ?: [0])) {
                $this->first = $item;
                $this->close = true;
                break;
            }
        }
    }

    /** @return int whole days left, negative once it is over */
    public static function days($expires)
    {
        return (int) floor(($expires - time()) / 86400);
    }

    public function title()
    {
        return $this->text->of('TITLE');
    }

    /** @return array the report for Admin2, which draws it with its own table */
    public function data()
    {
        $items = [];

        foreach ($this->all as $known) {
            $items[] = ['message' => sprintf(
                '%s: %s · %s',
                $known['address'],
                $this->text->of('DOMAIN') . ' ' . $this->cell($known['domain_expires'], $known['domain_note']),
                $this->text->of('CERTIFICATE') . ' ' . $this->cell($known['certificate_expires'], $known['certificate_note'])
            )];
        }

        return [
            'id' => 'domain-expiry',
            'title' => $this->title(),
            'provider' => 'domain-expiry',
            'component' => null,
            'status' => $this->status(),
            'message' => $this->summary(),
            'items' => $items,
        ];
    }

    /** @return string the report for the classic Admin */
    public function html()
    {
        $rows = '';

        foreach ($this->all as $known) {
            $rows .= '<tr><td>' . self::escape($known['address']) . '</td><td>'
                . self::escape($this->cell($known['domain_expires'], $known['domain_note'])) . '</td><td>'
                . self::escape($this->cell($known['certificate_expires'], $known['certificate_note'])) . '</td></tr>';
        }

        $head = '';

        foreach (['ADDRESS', 'DOMAIN', 'CERTIFICATE'] as $column) {
            $head .= '<th>' . self::escape($this->text->of($column)) . '</th>';
        }

        return '<div class="alert ' . ($this->status() === 'success' ? 'notice' : $this->status()) . '">' . self::escape($this->summary()) . '</div>'
            . ($rows === '' ? '' : "<table><thead><tr>$head</tr></thead><tbody>$rows</tbody></table>");
    }

    private function status()
    {
        if ($this->close && self::days($this->first['expires']) < 0) {
            return 'error';
        }

        return $this->close || $this->all === [] ? 'warning' : 'success';
    }

    private function summary()
    {
        if ($this->first === null) {
            return $this->text->of($this->all === [] ? 'NOTHING' : 'NO_DATES');
        }

        return $this->text->of(
            $this->close ? 'CLOSE' : 'ALL_FAR',
            $this->text->of($this->first['what']),
            $this->first['name'],
            $this->text->when($this->first['expires'])
        );
    }

    private function cell($expires, $note)
    {
        return $expires === null
            ? $this->text->of('NOTE_' . strtoupper($note))
            : gmdate('Y-m-d', $expires) . ' (' . $this->text->when($expires) . ')';
    }

    private static function escape($text)
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
