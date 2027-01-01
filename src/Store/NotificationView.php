<?php

namespace Hgabka\NotificationBundle\Store;

use DateTimeImmutable;
use Hgabka\NotificationBundle\Notify\Severity;

/**
 * A notification as one user sees it.
 */
final readonly class NotificationView
{
    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $routeParameters
     */
    public function __construct(
        public int $id,
        public string $title,
        public array $params,
        public string $domain,
        public Severity $severity,
        public ?string $detail,
        public ?string $route,
        public array $routeParameters,
        public int $count,
        public DateTimeImmutable $updatedAt,
        public ?DateTimeImmutable $resolvedAt,
        public bool $read,
        public string $type = '',
    ) {
    }

    public function withoutRoute(): self
    {
        return new self(...['route' => null, 'routeParameters' => []] + get_object_vars($this));
    }
}
