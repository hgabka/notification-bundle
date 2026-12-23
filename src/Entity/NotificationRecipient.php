<?php

namespace Hgabka\NotificationBundle\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * A named user of a notification.
 */
#[ORM\Entity]
#[ORM\Table(name: 'hg_notification_recipient')]
#[ORM\Index(name: 'hg_notification_recipient_user_idx', columns: ['user_identifier'])]
class NotificationRecipient
{
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: Notification::class)]
    #[ORM\JoinColumn(name: 'notification_id', nullable: false, onDelete: 'CASCADE')]
    private ?Notification $notification = null;

    #[ORM\Id]
    #[ORM\Column(name: 'user_identifier', length: 180)]
    private string $userIdentifier = '';
}
