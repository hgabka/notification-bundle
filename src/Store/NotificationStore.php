<?php

namespace Hgabka\NotificationBundle\Store;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Types\Types;
use Hgabka\NotificationBundle\Notify\Notice;
use Hgabka\NotificationBundle\Notify\Severity;
use Psr\Clock\ClockInterface;

/**
 * Works on the connection, not on the entity manager: a notification must not flush the changes of whoever sends it,
 * and it must work when the entity manager is closed (a failed message).
 *
 * The entities only describe the tables.
 */
class NotificationStore
{
    private const string TABLE = 'hg_notification';
    private const string RECIPIENT = 'hg_notification_recipient';
    private const string READ = 'hg_notification_read';

    /** a lasting trouble that is still there becomes unread again after this long */
    private const string REMIND_AFTER = '-1 day';

    public function __construct(
        private readonly Connection $connection,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @param list<string> $users
     *
     * @throws Exception
     */
    public function save(Notice $notice, ?string $role, array $users): void
    {
        $this->connection->transactional(function () use ($notice, $role, $users): void {
            $now = $this->clock->now();
            $open = $this->connection->fetchAssociative(
                'SELECT id, severity, occurrences, renewed_occurrence, params, updated_at FROM ' . self::TABLE . ' WHERE notice_key = ? AND resolved_at IS NULL ORDER BY id DESC',
                [$notice->key]
            );
            $data = [
                'notice_key' => $notice->key,
                'title' => $notice->title,
                'params' => $notice->params,
                'domain' => $notice->domain,
                'severity' => $notice->severity->value,
                'detail' => null === $notice->detail ? null : mb_substr($notice->detail, 0, 500),
                'route' => $notice->route,
                'route_params' => $notice->routeParameters,
                'role' => $role,
                'occurrences' => false === $open ? 1 : (int) $open['occurrences'] + 1,
                'updated_at' => $now,
            ];
            $types = ['params' => Types::JSON, 'route_params' => Types::JSON, 'updated_at' => Types::DATETIME_IMMUTABLE, 'created_at' => Types::DATETIME_IMMUTABLE];

            if (false !== $open && $notice->standing) {
                $data['occurrences'] = (int) $open['occurrences'];
                $data['renewed_occurrence'] = (int) $open['renewed_occurrence'];
                if ($notice->severity->value > (int) $open['severity'] || (array) json_decode((string) $open['params'], true) !== $notice->params) {
                    $this->connection->delete(self::READ, ['notification_id' => (int) $open['id']]);
                }
            } elseif (false !== $open) {
                $last = $this->date((string) $open['updated_at']);
                $renew = $notice->renew || $notice->severity->value > (int) $open['severity'] || $last <= $now->modify(self::REMIND_AFTER);
                $data['renewed_occurrence'] = $renew ? $data['occurrences'] : (int) $open['renewed_occurrence'];
            }

            if (false === $open) {
                $this->connection->insert(self::TABLE, $data + ['renewed_occurrence' => 1, 'created_at' => $now], $types);
                $id = (int) $this->connection->lastInsertId();
            } else {
                $id = (int) $open['id'];
                $this->connection->update(self::TABLE, $data, ['id' => $id], $types);
            }

            $this->writeRecipients($id, $users);
        });
    }

    /**
     * @param list<string> $users
     *
     * @throws Exception
     */
    public function setAudience(string $key, ?string $role, array $users): void
    {
        $this->connection->transactional(function () use ($key, $role, $users): void {
            foreach ($this->connection->fetchFirstColumn('SELECT id FROM ' . self::TABLE . ' WHERE notice_key = ? AND resolved_at IS NULL', [$key]) as $id) {
                $this->connection->update(self::TABLE, ['role' => $role], ['id' => (int) $id]);
                $this->writeRecipients((int) $id, $users);
            }
        });
    }

    /**
     * @throws Exception
     */
    public function resolve(string $key): void
    {
        $this->connection->executeStatement(
            'UPDATE ' . self::TABLE . ' SET resolved_at = ? WHERE notice_key = ? AND resolved_at IS NULL',
            [$this->clock->now(), $key],
            [Types::DATETIME_IMMUTABLE]
        );
    }

    /**
     * The newest first; only what the user may see.
     *
     * @param list<string> $roles the reachable roles of the user
     *
     * @throws Exception
     *
     * @return list<NotificationView>
     */
    public function find(string $user, array $roles, bool $openOnly = true, int $limit = 100, ?int $id = null): array
    {
        $query = $this->visible($user, $roles)
            ->select('n.*', 'r.seen_occurrences', 'r.shown_count')
            ->leftJoin('n', self::READ, 'r', 'r.notification_id = n.id AND r.user_identifier = :user')
            ->orderBy('n.updated_at', 'DESC')
            ->addOrderBy('n.id', 'DESC')
            ->setMaxResults($limit)
        ;
        if ($openOnly) {
            $query->andWhere('n.resolved_at IS NULL');
        }
        if (null !== $id) {
            $query->andWhere('n.id = :id')->setParameter('id', $id, ParameterType::INTEGER);
        }

        return array_map($this->view(...), $query->executeQuery()->fetchAllAssociative());
    }

    /**
     * @param list<string> $roles
     *
     * @throws Exception
     */
    public function countUnread(string $user, array $roles): int
    {
        return (int) $this->visible($user, $roles)
            ->select('COUNT(n.id)')
            ->andWhere('n.resolved_at IS NULL')
            ->andWhere('NOT EXISTS (SELECT 1 FROM ' . self::READ . ' r WHERE r.notification_id = n.id AND r.user_identifier = :user AND r.seen_occurrences >= n.renewed_occurrence)')
            ->executeQuery()
            ->fetchOne()
        ;
    }

    /**
     * The caller has to know that the user sees the notification.
     *
     * @throws Exception
     */
    public function markRead(int $id, string $user): void
    {
        $row = $this->connection->fetchAssociative(
            'SELECT n.occurrences, n.renewed_occurrence, r.seen_occurrences, r.shown_count FROM ' . self::TABLE . ' n LEFT JOIN ' . self::READ . ' r ON r.notification_id = n.id AND r.user_identifier = ? WHERE n.id = ?',
            [$user, $id]
        );
        if (false === $row) {
            return;
        }

        $data = [
            'seen_occurrences' => (int) $row['occurrences'],
            'shown_count' => $this->count($row),
            'read_at' => $this->clock->now(),
        ];
        $types = ['read_at' => Types::DATETIME_IMMUTABLE];
        if (null === $row['seen_occurrences']) {
            $this->connection->insert(self::READ, $data + ['notification_id' => $id, 'user_identifier' => $user], $types);
        } else {
            $this->connection->update(self::READ, $data, ['notification_id' => $id, 'user_identifier' => $user], $types);
        }
    }

    /**
     * @param list<string> $roles
     *
     * @throws Exception
     */
    public function markAllRead(string $user, array $roles): void
    {
        foreach ($this->find($user, $roles, true, 1000) as $view) {
            if (!$view->read) {
                $this->markRead($view->id, $user);
            }
        }
    }

    /**
     * @throws Exception
     */
    public function resolveById(int $id): void
    {
        $this->connection->executeStatement(
            'UPDATE ' . self::TABLE . ' SET resolved_at = ? WHERE id = ? AND resolved_at IS NULL',
            [$this->clock->now(), $id],
            [Types::DATETIME_IMMUTABLE, ParameterType::INTEGER]
        );
    }

    /**
     * @throws Exception
     *
     * @return int how many were deleted
     */
    public function prune(DateTimeImmutable $before): int
    {
        return $this->connection->transactional(function () use ($before): int {
            $ids = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM ' . self::TABLE . ' WHERE updated_at < ?', [$before], [Types::DATETIME_IMMUTABLE]));
            foreach (array_chunk($ids, 500) as $chunk) {
                // not left to the database: the foreign keys may be off
                foreach ([self::READ => 'notification_id', self::RECIPIENT => 'notification_id', self::TABLE => 'id'] as $table => $column) {
                    $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE %s IN (?)', $table, $column), [$chunk], [ArrayParameterType::INTEGER]);
                }
            }

            return count($ids);
        });
    }

    /**
     * Named users only see theirs; without names the role decides.
     *
     * @param list<string> $roles
     */
    private function visible(string $user, array $roles): QueryBuilder
    {
        $mine = 'EXISTS (SELECT 1 FROM ' . self::RECIPIENT . ' p WHERE p.notification_id = n.id AND p.user_identifier = :user)';
        $query = $this->connection->createQueryBuilder()->from(self::TABLE, 'n')->setParameter('user', $user);
        if ([] === $roles) {
            return $query->where($mine);
        }

        return $query
            ->where($mine . ' OR (n.role IN (:roles) AND NOT EXISTS (SELECT 1 FROM ' . self::RECIPIENT . ' a WHERE a.notification_id = n.id))')
            ->setParameter('roles', $roles, ArrayParameterType::STRING)
        ;
    }

    /**
     * @param list<string> $users
     *
     * @throws Exception
     */
    private function writeRecipients(int $id, array $users): void
    {
        $this->connection->delete(self::RECIPIENT, ['notification_id' => $id]);
        foreach ($users as $user) {
            $this->connection->insert(self::RECIPIENT, ['notification_id' => $id, 'user_identifier' => $user]);
        }
    }

    /**
     * @param array<string, mixed> $row
     *
     * @throws Exception
     */
    private function view(array $row): NotificationView
    {
        return new NotificationView(
            (int) $row['id'],
            (string) $row['title'],
            (array) json_decode((string) $row['params'], true),
            (string) $row['domain'],
            Severity::from((int) $row['severity']),
            null === $row['detail'] ? null : (string) $row['detail'],
            null === $row['route'] ? null : (string) $row['route'],
            (array) json_decode((string) $row['route_params'], true),
            $this->count($row),
            $this->date((string) $row['updated_at']),
            null === $row['resolved_at'] ? null : $this->date((string) $row['resolved_at']),
            $this->isRead($row),
        );
    }

    /**
     * @param array<string, mixed> $row of a notification with the reading of the user
     */
    private function isRead(array $row): bool
    {
        return null !== $row['seen_occurrences'] && (int) $row['seen_occurrences'] >= (int) $row['renewed_occurrence'];
    }

    /**
     * What the user has to be told: the occurrences since their last reading; a read one keeps the number it was read
     * with (and grows by what came silently since).
     *
     * @param array<string, mixed> $row
     */
    private function count(array $row): int
    {
        $count = (int) $row['occurrences'];
        if (null === $row['seen_occurrences']) {
            return $count;
        }
        $since = $count - (int) $row['seen_occurrences'];

        return $this->isRead($row) ? (int) $row['shown_count'] + $since : $since;
    }

    /**
     * @throws Exception
     */
    private function date(string $value): DateTimeImmutable
    {
        return $this->connection->convertToPHPValue($value, Types::DATETIME_IMMUTABLE);
    }
}
