<?php

namespace Hgabka\NotificationBundle\Source;

use Hgabka\NotificationBundle\Notify\Notice;
use Hgabka\NotificationBundle\Notify\NotifierInterface;
use Hgabka\NotificationBundle\Notify\Severity;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Exception\HandlerFailedException;

/**
 * A message that will not be tried again. One notification per message class; it is not resolved by itself, as the
 * failed messages stay until somebody deals with them. The text of the exception is left out: it may hold personal data.
 */
final readonly class MessengerFailureListener
{
    /**
     * @param list<string> $users
     */
    public function __construct(
        private NotifierInterface $notifier,
        #[Autowire('%hgabka_notification.messenger.role%')]
        private ?string $role = null,
        #[Autowire('%hgabka_notification.messenger.users%')]
        private array $users = [],
    ) {
    }

    // after the listener of the retries (priority 100) has decided
    #[AsEventListener]
    public function __invoke(WorkerMessageFailedEvent $event): void
    {
        if ($event->willRetry()) {
            return;
        }

        $class = $event->getEnvelope()->getMessage()::class;
        $error = $event->getThrowable();
        if ($error instanceof HandlerFailedException && null !== $error->getPrevious()) {
            $error = $error->getPrevious();
        }

        $this->notifier->notify(new Notice(
            key: 'messenger.failed.' . mb_substr($class, -170),
            title: 'hg_notification.source.messenger',
            params: ['%message%' => $this->shortName($class)],
            severity: Severity::Error,
            role: $this->role,
            recipients: $this->users,
            type: 'messenger',
            detail: $this->shortName($error::class),
            renew: true,
        ));
    }

    private function shortName(string $class): string
    {
        $position = strrpos($class, '\\');

        return false === $position ? $class : substr($class, $position + 1);
    }
}
