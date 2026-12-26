<?php

namespace Hgabka\NotificationBundle\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * A kind of notification a user does not want to be told about.
 */
#[ORM\Entity]
#[ORM\Table(name: 'hg_notification_mute')]
class NotificationMute
{
    #[ORM\Id]
    #[ORM\Column(name: 'user_identifier', length: 180)]
    private string $userIdentifier = '';

    #[ORM\Id]
    #[ORM\Column(name: 'notice_type', length: 190)]
    private string $type = '';
}
