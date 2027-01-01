<?php

namespace Hgabka\NotificationBundle;

use Hgabka\CronBundle\Alert\JobAlertEvent;
use Hgabka\NodeBundle\LinkCheck\LinksCheckedEvent;
use Hgabka\NotificationBundle\Source\BrokenLinksListener;
use Hgabka\NotificationBundle\Source\CronAlertListener;
use Hgabka\NotificationBundle\Source\ExceptionListener;
use Hgabka\NotificationBundle\Source\MailFailureListener;
use Hgabka\NotificationBundle\Source\MessengerFailureListener;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\Mailer\Event\FailedMessageEvent;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;

class HgabkaNotificationBundle extends AbstractBundle
{
    /** the name of the source => its listener and the event it needs */
    private const array SOURCES = [
        'exceptions' => [ExceptionListener::class, ExceptionEvent::class],
        'messenger' => [MessengerFailureListener::class, WorkerMessageFailedEvent::class],
        'cron' => [CronAlertListener::class, JobAlertEvent::class],
        'mail' => [MailFailureListener::class, FailedMessageEvent::class],
        'links' => [BrokenLinksListener::class, LinksCheckedEvent::class],
    ];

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
                        ->append($this->source('exceptions', false, 'Errors of the requests (not found, denied and bad request are not errors)'))
                        ->append($this->source('messenger', true, 'Messages that failed for good (no more retries)'))
                        ->append($this->source('cron', true, 'Scheduled jobs in trouble (hgabka/cron-bundle)'))
                        ->append($this->source('mail', true, 'Mails the transport could not send'))
                        ->append($this->source('links', true, 'Broken links of the content (hgabka/node-bundle)'))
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
        $parameters = $container->parameters()
            ->set('hgabka_notification.default_role', $config['default_role'])
            ->set('hgabka_notification.retention_days', $config['retention_days'])
        ;

        $container->import('../config/services.php');
        $container->services()->set(Security\RouteAccess::class)->autowire();

        $types = [];
        foreach (self::SOURCES as $name => [$listener, $event]) {
            $source = $config['sources'][$name];
            $parameters
                ->set(sprintf('hgabka_notification.%s.role', $name), $source['role'])
                ->set(sprintf('hgabka_notification.%s.users', $name), $source['users'])
            ;
            // only where what it listens to is installed
            if ($source['enabled'] && class_exists($event)) {
                $container->services()->set($listener)->autowire()->autoconfigure();
                $types[$name] = ['role' => $source['role'], 'users' => $source['users']];
            }
        }
        $parameters->set('hgabka_notification.builtin_types', $types);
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

    private function source(string $name, bool $enabled, string $info): ArrayNodeDefinition
    {
        $node = new TreeBuilder($name)->getRootNode();
        $node->info($info);
        $enabled ? $node->canBeDisabled() : $node->canBeEnabled();
        $node->children()
            ->scalarNode('role')->info('Who sees them; empty: the default_role')->defaultNull()->end()
            ->arrayNode('users')
                ->info('User identifiers: only they see them, the role does not count')
                ->scalarPrototype()->end()
                ->defaultValue([])
            ->end()
        ->end();

        return $node;
    }
}
