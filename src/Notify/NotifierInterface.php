<?php

namespace Hgabka\NotificationBundle\Notify;

use Symfony\Component\Security\Core\User\UserInterface;

/**
 * No method throws: a notification must not break what it is about. Failures are logged.
 */
interface NotifierInterface
{
    public function notify(Notice $notice): void;

    /**
     * The matter is over: it leaves the bell of everyone.
     */
    public function resolve(string $key): void;

    /**
     * Changes who sees the open notification of the matter, e.g. when the assigned users change.
     *
     * @param iterable<string|UserInterface> $recipients
     * @param null|string                    $role       who sees it without recipients; null: the default_role
     */
    public function setRecipients(string $key, iterable $recipients, ?string $role = null): void;
}
