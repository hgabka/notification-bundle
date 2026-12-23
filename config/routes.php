<?php

use Hgabka\NotificationBundle\Controller\NotificationController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

// import it under the prefix of the admin (behind its firewall)
return static function (RoutingConfigurator $routes): void {
    $routes->add('hgabka_notification_list', '/notifications')->controller([NotificationController::class, 'list'])->methods(['GET']);
    $routes->add('hgabka_notification_menu', '/notifications/menu')->controller([NotificationController::class, 'menu'])->methods(['GET']);
    $routes->add('hgabka_notification_open', '/notifications/{id}/open')->controller([NotificationController::class, 'open'])->methods(['GET'])->requirements(['id' => '\d+']);
    $routes->add('hgabka_notification_read_all', '/notifications/read-all')->controller([NotificationController::class, 'readAll'])->methods(['POST']);
    $routes->add('hgabka_notification_read', '/notifications/{id}/read')->controller([NotificationController::class, 'read'])->methods(['POST'])->requirements(['id' => '\d+']);
    $routes->add('hgabka_notification_resolve', '/notifications/{id}/resolve')->controller([NotificationController::class, 'resolve'])->methods(['POST'])->requirements(['id' => '\d+']);
};
