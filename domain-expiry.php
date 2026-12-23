<?php

namespace Grav\Plugin;

use Composer\Autoload\ClassLoader;
use Grav\Common\Plugin;
use Grav\Plugin\DomainExpiry\Report;
use Grav\Plugin\DomainExpiry\Watch;
use RocketTheme\Toolbox\Event\Event;

/**
 * Domain Expiry: when the domain and the SSL certificate of the site run out, in the Admin and by email.
 */
class DomainExpiryPlugin extends Plugin
{
    /** @return array */
    public static function getSubscribedEvents()
    {
        return [
            'onSchedulerInitialized' => ['onSchedulerInitialized', 0],
            // Tools > Reports, in the classic Admin (Grav 1.7) and in Admin2 (Grav 2).
            'onAdminGenerateReports' => ['onAdminGenerateReports', 0],
            'onApiGenerateReports' => ['onApiGenerateReports', 0],
        ];
    }

    /** @return ClassLoader */
    public function autoload()
    {
        $loader = new ClassLoader();
        $loader->addPsr4('Grav\\Plugin\\DomainExpiry\\', __DIR__ . '/classes/');
        $loader->register();

        return $loader;
    }

    public function onSchedulerInitialized(Event $event)
    {
        if (!$this->config->get('plugins.domain-expiry.scheduler', true)) {
            return;
        }

        $job = $event['scheduler']->addFunction('Grav\Plugin\DomainExpiry\Watch::scheduled', [], 'domain-expiry');
        $job->at((string) $this->config->get('plugins.domain-expiry.scheduler_at', '15 6 * * *'));
        $job->backlink('/plugins/domain-expiry');
    }

    public function onAdminGenerateReports(Event $event)
    {
        $report = $this->report();
        $reports = $event['reports'];
        $reports[$report->title()] = $report->html();
        $event['reports'] = $reports;
    }

    public function onApiGenerateReports(Event $event)
    {
        $reports = $event['reports'];
        $reports[] = $this->report()->data();
        $event['reports'] = $reports;
    }

    /** The first visit reads the dates; after that the scheduler keeps them, and a visit only reads what is overdue. */
    private function report()
    {
        $watch = new Watch($this->grav);
        $watch->dates()->remember($this->grav['uri']->host());
        $watch->read(10);

        return new Report($this->grav, $watch->dates());
    }
}
