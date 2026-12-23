<?php

namespace Hgabka\NotificationBundle;

use Hgabka\NotificationBundle\Source\ExceptionListener;
use Hgabka\NotificationBundle\Source\MessengerFailureListener;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;

class HgabkaNotificationBundle extends AbstractBundle
{
    protected string $extensionAlias = 'hgabka_notification';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('default_role')
                    ->info('Who sees a notification that names neither a role nor users')
                    ->cannotBeEmpty()
                    ->defaultValue('ROLE_SUPER_ADMIN')
                ->end()
                ->integerNode('retention_days')
                    ->info('Notifications without news for this long are deleted')
                    ->min(1)
                    ->defaultValue(90)
                ->end()
                ->booleanNode('header')
                    ->info('The bell in the header of the Sonata layout; false: put it where you like with {{ hgabka_notification_bell() }}')
                    ->defaultTrue()
                ->end()
                ->arrayNode('sources')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('exceptions')
                            ->info('Errors of the requests (not found, denied and bad request are not errors)')
                            ->canBeEnabled()
                            ->children()
                                ->scalarNode('role')->info('Who sees them; empty: the default_role')->defaultNull()->end()
                                ->arrayNode('users')
                                    ->info('User identifiers: only they see them, the role does not count')
                                    ->scalarPrototype()->end()
                                    ->defaultValue([])
                                ->end()
                            ->end()
                        ->end()
                        ->arrayNode('messenger')
                            ->info('Messages that failed for good (no more retries)')
                            ->canBeDisabled()
                            ->children()
                                ->scalarNode('role')->info('Who sees them; empty: the default_role')->defaultNull()->end()
                                ->arrayNode('users')
                                    ->info('User identifiers: only they see them, the role does not count')
                                    ->scalarPrototype()->end()
                                    ->defaultValue([])
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end()
        ;
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->parameters()
            ->set('hgabka_notification.default_role', $config['default_role'])
            ->set('hgabka_notification.retention_days', $config['retention_days'])
            ->set('hgabka_notification.exceptions.role', $config['sources']['exceptions']['role'])
            ->set('hgabka_notification.exceptions.users', $config['sources']['exceptions']['users'])
            ->set('hgabka_notification.messenger.role', $config['sources']['messenger']['role'])
            ->set('hgabka_notification.messenger.users', $config['sources']['messenger']['users'])
        ;

        $container->import('../config/services.php');

        if ($config['sources']['exceptions']['enabled']) {
            $container->services()->set(ExceptionListener::class)->autowire()->autoconfigure();
        }

        if ($config['sources']['messenger']['enabled'] && class_exists(WorkerMessageFailedEvent::class)) {
            $container->services()->set(MessengerFailureListener::class)->autowire()->autoconfigure();
        }
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->extension('doctrine', [
            'orm' => [
                'mappings' => [
                    'HgabkaNotificationBundle' => [
                        'type' => 'attribute',
                        'is_bundle' => false,
                        'dir' => __DIR__ . '/Entity',
                        'prefix' => 'Hgabka\NotificationBundle\Entity',
                    ],
                ],
            ],
        ]);

        // A configured path comes before the one of Sonata, so every layout extending the Sonata one gets the bell.
        $header = true;
        foreach ($builder->getExtensionConfig($this->extensionAlias) as $config) {
            $header = $config['header'] ?? $header;
        }
        if ($header) {
            $container->extension('twig', ['paths' => [__DIR__ . '/../templates/sonata' => 'SonataAdmin']]);
        }
    }
}
