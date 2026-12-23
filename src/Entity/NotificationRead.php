<?php

namespace Hgabka\NotificationBundle\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Who has read a notification.
 */
#[ORM\Entity]
#[ORM\Table(name: 'hg_notification_read')]
#[ORM\Index(name: 'hg_notification_read_user_idx', columns: ['user_identifier'])]
class NotificationRead
{
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: Notification::class)]
    #[ORM\JoinColumn(name: 'notification_id', nullable: false, onDelete: 'CASCADE')]
    private ?Notification $notification = null;

    #[ORM\Id]
    #[ORM\Column(name: 'user_identifier', length: 180)]
    private string $userIdentifier = '';

    #[ORM\Column(name: 'read_at', type: Types::DATETIME_IMMUTABLE)]
    private ?DateTimeImmutable $readAt = null;
}
