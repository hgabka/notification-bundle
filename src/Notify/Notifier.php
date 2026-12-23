<?php

namespace Hgabka\NotificationBundle\Notify;

use Hgabka\NotificationBundle\Store\NotificationStore;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\User\UserInterface;
use Throwable;

final readonly class Notifier implements NotifierInterface
{
    public function __construct(
        private NotificationStore $store,
        #[Autowire('%hgabka_notification.default_role%')]
        private string $defaultRole,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function notify(Notice $notice): void
    {
        $this->safely($notice->key, function () use ($notice): void {
            $users = $this->identifiers($notice->recipients);
            $this->store->save($notice, [] === $users ? ($notice->role ?? $this->defaultRole) : null, $users);
        });
    }

    public function resolve(string $key): void
    {
        $this->safely($key, fn () => $this->store->resolve($key));
    }

    public function setRecipients(string $key, iterable $recipients, ?string $role = null): void
    {
        $this->safely($key, function () use ($key, $recipients, $role): void {
            $users = $this->identifiers($recipients);
            $this->store->setAudience($key, [] === $users ? ($role ?? $this->defaultRole) : null, $users);
        });
    }

    /**
     * @param iterable<string|UserInterface> $recipients
     *
     * @return list<string>
     */
    private function identifiers(iterable $recipients): array
    {
        $users = [];
        foreach ($recipients as $recipient) {
            $users[] = $recipient instanceof UserInterface ? $recipient->getUserIdentifier() : $recipient;
        }

        return array_values(array_unique(array_filter($users, static fn (string $user): bool => '' !== $user)));
    }

    private function safely(string $key, callable $work): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            $this->logger?->error('The notification "{key}" could not be saved: {message}', ['key' => $key, 'message' => $e->getMessage(), 'exception' => $e]);
        }
    }
}
