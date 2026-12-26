<?php

namespace Hgabka\NotificationBundle\Source;

use Hgabka\CronBundle\Alert\JobAlert;
use Hgabka\CronBundle\Alert\JobAlertEvent;
use Hgabka\CronBundle\Alert\JobRecoveredEvent;
use Hgabka\NotificationBundle\Notify\Notice;
use Hgabka\NotificationBundle\Notify\NotifierInterface;
use Hgabka\NotificationBundle\Notify\Severity;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Scheduled jobs in trouble (hgabka/cron-bundle). The notification is closed when the job is well again.
 */
final readonly class CronAlertListener
{
    /**
     * @param list<string> $users
     */
    public function __construct(
        private NotifierInterface $notifier,
        #[Autowire('%hgabka_notification.cron.role%')]
        private ?string $role = null,
        #[Autowire('%hgabka_notification.cron.users%')]
        private array $users = [],
    ) {
    }

    #[AsEventListener]
    public function onAlert(JobAlertEvent $event): void
    {
        $alert = $event->alert;
        $code = $alert->run?->getExitCode();

        $this->notifier->notify(new Notice(
            key: $this->key($alert->job->name),
            title: 'hg_notification.source.cron.' . $alert->kind,
            params: ['%job%' => $alert->job->name],
            severity: JobAlert::OVERDUE === $alert->kind ? Severity::Warning : Severity::Error,
            route: 'admin_hgabka_cron_cronrun_list',
            role: $this->role,
            recipients: $this->users,
            type: 'cron',
            detail: null === $code ? null : 'exit ' . $code,
            renew: true,
        ));
    }

    #[AsEventListener]
    public function onRecovered(JobRecoveredEvent $event): void
    {
        $this->notifier->resolve($this->key($event->job));
    }

    private function key(string $job): string
    {
        return 'cron.' . mb_substr($job, 0, 180);
    }
}
