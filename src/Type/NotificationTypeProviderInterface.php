<?php

namespace Hgabka\NotificationBundle\Type;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * The project names its kinds of notifications. With autoconfiguration it only has to be a service; a provider of the
 * project wins over the bundle for the same name.
 */
#[AutoconfigureTag(self::TAG)]
interface NotificationTypeProviderInterface
{
    public const string TAG = 'hgabka_notification.type_provider';

    /**
     * @return iterable<NotificationType>
     */
    public function types(): iterable;
}
