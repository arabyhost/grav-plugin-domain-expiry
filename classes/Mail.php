<?php

namespace Grav\Plugin\DomainExpiry;

use Grav\Common\Grav;
use Grav\Plugin\Email\Utils;

/**
 * The email, sent through Grav's own Email plugin.
 */
class Mail
{
    /** @var Grav */
    private $grav;

    public function __construct(Grav $grav)
    {
        $this->grav = $grav;
    }

    /** @param array[] $lines the dates to write about, the closest first */
    public function send(array $lines)
    {
        $config = $this->grav['config'];
        $to = $config->get('plugins.domain-expiry.to') ?: $config->get('plugins.email.to');

        if (!$to || !isset($this->grav['Email']) || !class_exists(Utils::class)) {
            $this->grav['log']->warning('domain-expiry: ' . implode(', ', array_column($lines, 'name'))
                . ' will expire soon, and no email was sent: the Email plugin is not set up, or there is no address to write to.');

            return false;
        }

        $text = new Text($this->grav);
        $first = reset($lines);
        $body = '<p>' . self::escape($text->of('MAIL_INTRO')) . '</p><ul>';

        foreach ($lines as $line) {
            $body .= '<li>' . self::escape($this->line($text, $line)) . '</li>';
        }

        $body .= '</ul><p>' . self::escape($text->of('MAIL_ADVICE')) . '</p>';

        try {
            $sent = Utils::sendEmail(['subject' => $this->line($text, $first), 'body' => $body, 'to' => $to]) > 0;
        } catch (\Throwable $e) {
            $sent = false;
        }

        if (!$sent) {
            $this->grav['log']->error('domain-expiry: the email about ' . implode(', ', array_column($lines, 'name')) . ' could not be sent.');
        }

        return $sent;
    }

    private function line(Text $text, array $line)
    {
        return $text->of('MAIL_' . $line['what'] . ($line['expires'] < time() ? '_OVER' : ''), $line['name'], $text->when($line['expires']), gmdate('Y-m-d', $line['expires']));
    }

    private static function escape($text)
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
