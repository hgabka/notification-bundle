<?php

namespace Hgabka\NotificationBundle\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * The table of the notifications. It is written and read by the NotificationStore.
 */
#[ORM\Entity]
#[ORM\Table(name: 'hg_notification')]
#[ORM\Index(name: 'hg_notification_key_idx', columns: ['notice_key', 'resolved_at'])]
#[ORM\Index(name: 'hg_notification_updated_idx', columns: ['updated_at'])]
class Notification
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(name: 'notice_key', length: 190)]
    private string $key = '';

    /** what kind of matter it is (for muting); null: the title says it */
    #[ORM\Column(name: 'notice_type', length: 190, nullable: true)]
    private ?string $type = null;

    #[ORM\Column(length: 255)]
    private string $title = '';

    /** @var array<string, mixed> */
    #[ORM\Column(type: Types::JSON)]
    private array $params = [];

    #[ORM\Column(length: 100)]
    private string $domain = 'messages';

    #[ORM\Column(type: Types::SMALLINT)]
    private int $severity = 1;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $detail = null;

    #[ORM\Column(length: 190, nullable: true)]
    private ?string $route = null;

    /** @var array<string, mixed> */
    #[ORM\Column(name: 'route_params', type: Types::JSON)]
    private array $routeParams = [];

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $role = null;

    #[ORM\Column]
    private int $occurrences = 1;

    /** the occurrence that made it unread last: whoever read an earlier one has not seen this */
    #[ORM\Column(name: 'renewed_occurrence')]
    private int $renewedOccurrence = 1;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private ?DateTimeImmutable $createdAt = null;

    #[ORM\Column(name: 'updated_at', type: Types::DATETIME_IMMUTABLE)]
    private ?DateTimeImmutable $updatedAt = null;

    #[ORM\Column(name: 'resolved_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $resolvedAt = null;

    public function getId(): ?int
    {
        return $this->id;
    }
}
