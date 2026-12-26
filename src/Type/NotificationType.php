<?php

namespace Hgabka\NotificationBundle\Type;

/**
 * A kind of notification, as the settings of a user show it.
 */
final readonly class NotificationType
{
    /**
     * @param string      $name    the "type" of the notices
     * @param string      $label   translation key (or plain text)
     * @param null|string $role    only those with it are offered the setting; null: everyone
     * @param bool        $mutable false: nobody may mute it
     */
    public function __construct(
        public string $name,
        public string $label,
        public string $domain = 'messages',
        public ?string $role = null,
        public bool $mutable = true,
    ) {
    }
}
