<?php

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure()
    ;

    $services->load('Hgabka\\NotificationBundle\\', '../src/')
        ->exclude('../src/{Entity,Notify/Notice.php,Notify/Severity.php,Type/NotificationType.php,Source,Store/{NotificationView,TableMap}.php,HgabkaNotificationBundle.php}')
    ;
};
