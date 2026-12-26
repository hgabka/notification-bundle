<?php

namespace Hgabka\NotificationBundle\Source;

use Hgabka\NotificationBundle\Notify\Notice;
use Hgabka\NotificationBundle\Notify\NotifierInterface;
use Hgabka\NotificationBundle\Notify\Severity;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Mailer\Event\FailedMessageEvent;

/**
 * A mail the transport could not send, whoever sent it. Neither the address nor the text of the error is kept.
 */
final readonly class MailFailureListener
{
    /**
     * @param list<string> $users
     */
    public function __construct(
        private NotifierInterface $notifier,
        #[Autowire('%hgabka_notification.mail.role%')]
        private ?string $role = null,
        #[Autowire('%hgabka_notification.mail.users%')]
        private array $users = [],
    ) {
    }

    #[AsEventListener]
    public function __invoke(FailedMessageEvent $event): void
    {
        $class = $event->getError()::class;
        $position = strrpos($class, '\\');

        $this->notifier->notify(new Notice(
            key: 'mail.failed',
            title: 'hg_notification.source.mail',
            severity: Severity::Error,
            role: $this->role,
            recipients: $this->users,
            type: 'mail',
            detail: false === $position ? $class : substr($class, $position + 1),
            renew: true,
        ));
    }
}
