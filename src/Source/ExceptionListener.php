<?php

namespace Hgabka\NotificationBundle\Source;

use Hgabka\NotificationBundle\Notify\Notice;
use Hgabka\NotificationBundle\Notify\NotifierInterface;
use Hgabka\NotificationBundle\Notify\Severity;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Exception\RequestExceptionInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

/**
 * Errors of the requests: the event the exception notifier of the logger bundle listens to. One notification per place
 * in the code. What is the fault of the visitor (not found, denied, bad request) is left out, and so is the text of the
 * exception: it may hold personal data.
 */
final readonly class ExceptionListener
{
    /**
     * @param list<string> $users
     */
    public function __construct(
        private NotifierInterface $notifier,
        #[Autowire('%hgabka_notification.exceptions.role%')]
        private ?string $role = null,
        #[Autowire('%hgabka_notification.exceptions.users%')]
        private array $users = [],
    ) {
    }

    #[AsEventListener]
    public function __invoke(ExceptionEvent $event): void
    {
        $error = $event->getThrowable();
        if ($error instanceof HttpExceptionInterface && $error->getStatusCode() < 500
            || $error instanceof AccessDeniedException
            || $error instanceof AuthenticationException
            || $error instanceof RequestExceptionInterface) {
            return;
        }

        $class = $error::class;
        $position = strrpos($class, '\\');

        $this->notifier->notify(new Notice(
            key: 'exception.' . sha1($class . '|' . $error->getFile() . '|' . $error->getLine()),
            title: 'hg_notification.source.exception',
            params: ['%exception%' => false === $position ? $class : substr($class, $position + 1)],
            severity: Severity::Error,
            role: $this->role,
            recipients: $this->users,
            type: 'exceptions',
            detail: basename($error->getFile()) . ':' . $error->getLine(),
        ));
    }
}
