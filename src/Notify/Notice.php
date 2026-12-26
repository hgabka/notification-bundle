<?php

namespace Hgabka\NotificationBundle\Notify;

use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Something that needs attention. It is addressed either to named users or, without them, to a role.
 */
final readonly class Notice
{
    /**
     * @param string                         $key             of the matter: a second notice of an open one updates it and counts
     * @param string                         $title           translation key (or plain text); %count% is filled in
     * @param array<string, mixed>           $params          of the title
     * @param null|string                    $route           where the matter can be handled
     * @param array<string, mixed>           $routeParameters
     * @param null|string                    $role            who sees it without named users; null: the default_role
     * @param iterable<string|UserInterface> $recipients      users or their identifiers: only they see it
     * @param null|string                    $detail          a short line; no personal data
     * @param bool                           $renew           unread again at every notice (an event, not a lasting trouble)
     * @param bool                           $standing        a state reported again and again: not counted, and unread again only
     *                                                        when the params or a worse severity say it has changed
     * @param null|string                    $type            what kind of matter it is, a user may mute it; null: the title
     */
    public function __construct(
        public string $key,
        public string $title,
        public array $params = [],
        public Severity $severity = Severity::Info,
        public ?string $route = null,
        public array $routeParameters = [],
        public ?string $role = null,
        public iterable $recipients = [],
        public ?string $detail = null,
        public string $domain = 'messages',
        public bool $renew = false,
        public bool $standing = false,
        public ?string $type = null,
    ) {
    }
}
