<?php

namespace Grav\Plugin\Console;

use Grav\Common\Grav;
use Grav\Console\ConsoleCommand;
use Grav\Plugin\DomainExpiry\Dates;
use Grav\Plugin\DomainExpiry\Report;
use Grav\Plugin\DomainExpiry\Watch;
use Symfony\Component\Console\Input\InputOption;

/**
 * bin/plugin domain-expiry check
 */
class CheckCommand extends ConsoleCommand
{
    protected function configure(): void
    {
        $this
            ->setName('check')
            ->setDescription('Reads the expiry dates now and lists them')
            ->addOption('mail', 'm', InputOption::VALUE_NONE, 'Also send the email, when a date reached one of the chosen days')
            ->addOption('fail-under', 'f', InputOption::VALUE_REQUIRED, 'End with exit code 1 when a date is closer than this many days', '0');
    }

    protected function serve(): int
    {
        // The email is drawn with Twig, which needs the theme.
        $this->initializeThemes();
        $io = $this->getIO();
        $watch = new Watch(Grav::instance());
        $watch->read(300, true);
        $all = $watch->dates()->all();

        if ($all === []) {
            $io->writeln('There is no address to watch. Write one in the plugin\'s settings (addresses).');

            return 2;
        }

        $io->table(['Address', 'Domain', 'Domain expires', 'Certificate expires'], array_map(static function ($known) {
            return [
                $known['address'],
                $known['domain'] ?? '',
                self::cell($known['domain_expires'], $known['domain_note']),
                self::cell($known['certificate_expires'], $known['certificate_note']),
            ];
        }, $all));

        if ($this->input->getOption('mail')) {
            $sent = $watch->warn();
            $io->writeln($sent === [] ? 'No email was sent.' : 'Email sent about ' . implode(', ', $sent) . '.');
        }

        $closest = Dates::closest($all[0]);

        return $closest !== PHP_INT_MAX && Report::days($closest) < (int) $this->input->getOption('fail-under') ? 1 : 0;
    }

    private static function cell($expires, $note)
    {
        return $expires === null ? $note : gmdate('Y-m-d', $expires) . ' (' . Report::days($expires) . ' days)';
    }
}
