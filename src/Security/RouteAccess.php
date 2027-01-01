<?php

namespace Hgabka\NotificationBundle\Security;

use Hgabka\NotificationBundle\Store\NotificationView;
use Sonata\AdminBundle\Admin\Pool;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Whether the user may open the page a notification leads to. The same notification is seen by many, so it is asked at
 * showing it. Only the pages of the Sonata admins are checked, the others are left to themselves.
 */
readonly class RouteAccess
{
    public function __construct(
        #[Autowire(service: 'sonata.admin.pool')]
        private Pool $pool,
    ) {
    }

    public function isAllowed(string $route): bool
    {
        foreach ($this->pool->getAdminServiceCodes() as $code) {
            $admin = $this->pool->getInstance($code);
            $prefix = $admin->getBaseRouteName() . '_';
            if (!str_starts_with($route, $prefix)) {
                continue;
            }

            // an admin with a child admin has the same beginning: the action is a single word
            $action = substr($route, strlen($prefix));
            if (!array_key_exists($action, ['list' => 1, 'show' => 1, 'edit' => 1, 'create' => 1, 'delete' => 1])) {
                continue;
            }

            return $admin->hasAccess($action);
        }

        return true;
    }

    /**
     * @param list<NotificationView> $notifications
     *
     * @return list<NotificationView> the ones leading to a forbidden page without their link
     */
    public function withoutForbidden(array $notifications): array
    {
        return array_map(
            fn (NotificationView $view) => null === $view->route || $this->isAllowed($view->route) ? $view : $view->withoutRoute(),
            $notifications,
        );
    }
}
