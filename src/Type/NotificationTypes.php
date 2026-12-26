<?php

namespace Hgabka\NotificationBundle\Type;

use Doctrine\DBAL\Exception;
use Hgabka\NotificationBundle\Store\NotificationStore;
use Hgabka\NotificationBundle\Store\NotificationView;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

use function in_array;

/**
 * The kinds of notifications and what a user has muted of them.
 */
final readonly class NotificationTypes
{
    /**
     * @param iterable<NotificationTypeProviderInterface>                  $providers
     * @param array<string, array{role: null|string, users: list<string>}> $sources   the built in sources which are on
     */
    public function __construct(
        private NotificationStore $store,
        #[AutowireIterator(NotificationTypeProviderInterface::TAG)]
        private iterable $providers = [],
        #[Autowire('%hgabka_notification.builtin_types%')]
        private array $sources = [],
        #[Autowire('%hgabka_notification.default_role%')]
        private string $defaultRole = 'ROLE_SUPER_ADMIN',
    ) {
    }

    /**
     * @throws Exception
     *
     * @return list<string> what is left out of the bell of the user
     */
    public function muted(string $user): array
    {
        $declared = $this->declared();

        return array_values(array_filter(
            $this->store->mutedTypes($user),
            static fn (string $type): bool => $declared[$type]->mutable ?? true,
        ));
    }

    /**
     * @return list<string> what nobody may mute
     */
    public function unmutable(): array
    {
        return array_keys(array_filter($this->declared(), static fn (NotificationType $type): bool => !$type->mutable));
    }

    /**
     * What the settings of the user show: the declared kinds meant for them, what they have been told of, and what
     * they have muted.
     *
     * @param list<string> $roles
     *
     * @throws Exception
     *
     * @return array<string, array{type: null|NotificationType, example: null|NotificationView, muted: bool}> by name
     */
    public function offered(string $user, array $roles): array
    {
        $declared = $this->declared();
        $muted = $this->muted($user);

        $names = [];
        foreach ($this->sources as $name => $source) {
            if ([] === $source['users'] ? in_array($source['role'] ?? $this->defaultRole, $roles, true) : in_array($user, $source['users'], true)) {
                $names[] = $name;
            }
        }
        foreach ($declared as $name => $type) {
            // the built in ones are decided above
            if (!isset($this->sources[$name]) && (null === $type->role || in_array($type->role, $roles, true))) {
                $names[] = $name;
            }
        }

        $examples = [];
        foreach ($this->store->find($user, $roles, false, 500) as $view) {
            $examples[$view->type] ??= $view;
        }

        $offered = [];
        foreach ([...$names, ...array_keys($examples), ...$muted] as $name) {
            $offered[$name] ??= ['type' => $declared[$name] ?? null, 'example' => $examples[$name] ?? null, 'muted' => in_array($name, $muted, true)];
        }

        return $offered;
    }

    /**
     * @return array<string, NotificationType>
     */
    private function declared(): array
    {
        $types = [];
        foreach ($this->providers as $provider) {
            foreach ($provider->types() as $type) {
                $types[$type->name] ??= $type;
            }
        }
        foreach ($this->sources as $name => $source) {
            $types[$name] ??= new NotificationType($name, 'hg_notification.type.' . $name);
        }

        return $types;
    }
}
