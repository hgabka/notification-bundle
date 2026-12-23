<?php

namespace Hgabka\NotificationBundle\Twig;

use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

/**
 * Who looks, and every role they reach.
 */
readonly class CurrentUser
{
    public function __construct(
        private TokenStorageInterface $tokens,
        private RoleHierarchyInterface $hierarchy,
    ) {
    }

    /**
     * @return null|array{string, list<string>}
     */
    public function get(): ?array
    {
        $token = $this->tokens->getToken();
        if (null === $token?->getUser()) {
            return null;
        }

        return [$token->getUserIdentifier(), $this->hierarchy->getReachableRoleNames($token->getRoleNames())];
    }
}
