<?php

namespace Hgabka\NotificationBundle\Store;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Hgabka\NotificationBundle\Entity\Notification;
use Hgabka\NotificationBundle\Entity\NotificationMute;
use Hgabka\NotificationBundle\Entity\NotificationRead;
use Hgabka\NotificationBundle\Entity\NotificationRecipient;
use Hgabka\NotificationBundle\Notify\Notice;
use Hgabka\NotificationBundle\Notify\Severity;
use LogicException;
use Psr\Clock\ClockInterface;

/**
 * Works on the connection, not on the entity manager: a notification must not flush the changes of whoever sends it,
 * and it must work when the entity manager is closed (a failed message).
 *
 * The entities only describe the tables: their names and columns are asked from Doctrine.
 */
class NotificationStore
{
    /** a lasting trouble that is still there becomes unread again after this long */
    private const string REMIND_AFTER = '-1 day';

    /** @var array<class-string, TableMap> */
    private array $maps = [];

    public function __construct(
        private readonly ManagerRegistry $registry,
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
        $this->connection()->transactional(function (Connection $connection) use ($notice, $role, $users): void {
            $now = $this->clock->now();
            $n = $this->map(Notification::class);
            $open = $connection->fetchAssociative(
                sprintf(
                    'SELECT %s FROM %s n WHERE n.%s = ? AND n.%s IS NULL ORDER BY n.%s DESC',
                    $n->select('n', 'id', 'severity', 'occurrences', 'renewedOccurrence', 'params', 'updatedAt'),
                    $n->name,
                    $n->column('key'),
                    $n->column('resolvedAt'),
                    $n->column('id')
                ),
                [$notice->key]
            );
            $data = [
                'key' => $notice->key,
                'type' => null === $notice->type ? null : mb_substr($notice->type, 0, 190),
                'title' => $notice->title,
                'params' => $notice->params,
                'domain' => $notice->domain,
                'severity' => $notice->severity->value,
                'detail' => null === $notice->detail ? null : mb_substr($notice->detail, 0, 500),
                'route' => $notice->route,
                'routeParams' => $notice->routeParameters,
                'role' => $role,
                'occurrences' => false === $open ? 1 : (int) $open['occurrences'] + 1,
                'updatedAt' => $now,
            ];
            $types = $n->row(['params' => Types::JSON, 'routeParams' => Types::JSON, 'updatedAt' => Types::DATETIME_IMMUTABLE, 'createdAt' => Types::DATETIME_IMMUTABLE]);

            if (false !== $open && $notice->standing) {
                $data['occurrences'] = (int) $open['occurrences'];
                $data['renewedOccurrence'] = (int) $open['renewedoccurrence'];
                if ($notice->severity->value > (int) $open['severity'] || (array) json_decode((string) $open['params'], true) !== $notice->params) {
                    $read = $this->map(NotificationRead::class);
                    $connection->delete($read->name, $read->row(['notification' => (int) $open['id']]));
                }
            } elseif (false !== $open) {
                $last = $this->date((string) $open['updatedat']);
                $renew = $notice->renew || $notice->severity->value > (int) $open['severity'] || $last <= $now->modify(self::REMIND_AFTER);
                $data['renewedOccurrence'] = $renew ? $data['occurrences'] : (int) $open['renewedoccurrence'];
            }

            if (false === $open) {
                $connection->insert($n->name, $n->row($data + ['renewedOccurrence' => 1, 'createdAt' => $now]), $types);
                $id = (int) $connection->lastInsertId();
            } else {
                $id = (int) $open['id'];
                $connection->update($n->name, $n->row($data), $n->row(['id' => $id]), $types);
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
        $this->connection()->transactional(function (Connection $connection) use ($key, $role, $users): void {
            $n = $this->map(Notification::class);
            $ids = $connection->fetchFirstColumn(
                sprintf('SELECT %s FROM %s WHERE %s = ? AND %s IS NULL', $n->column('id'), $n->name, $n->column('key'), $n->column('resolvedAt')),
                [$key]
            );
            foreach ($ids as $id) {
                $connection->update($n->name, $n->row(['role' => $role]), $n->row(['id' => (int) $id]));
                $this->writeRecipients((int) $id, $users);
            }
        });
    }

    /**
     * @throws Exception
     */
    public function resolve(string $key): void
    {
        $n = $this->map(Notification::class);
        $this->connection()->executeStatement(
            sprintf('UPDATE %s SET %3$s = ? WHERE %2$s = ? AND %3$s IS NULL', $n->name, $n->column('key'), $n->column('resolvedAt')),
            [$this->clock->now(), $key],
            [Types::DATETIME_IMMUTABLE]
        );
    }

    /**
     * The newest first; only what the user may see.
     *
     * @param list<string> $roles   the reachable roles of the user
     * @param list<string> $without types left out (muted)
     *
     * @throws Exception
     *
     * @return list<NotificationView>
     */
    public function find(string $user, array $roles, bool $openOnly = true, int $limit = 100, ?int $id = null, array $without = []): array
    {
        $n = $this->map(Notification::class);
        $read = $this->map(NotificationRead::class);
        $query = $this->visible($user, $roles)
            ->select(
                $n->select('n', 'id', 'type', 'title', 'params', 'domain', 'severity', 'detail', 'route', 'routeParams', 'occurrences', 'renewedOccurrence', 'updatedAt', 'resolvedAt'),
                $read->select('r', 'seenOccurrences', 'shownCount')
            )
            ->leftJoin('n', $read->name, 'r', sprintf('r.%s = n.%s AND r.%s = :user', $read->column('notification'), $n->column('id'), $read->column('userIdentifier')))
            ->orderBy('n.' . $n->column('updatedAt'), 'DESC')
            ->addOrderBy('n.' . $n->column('id'), 'DESC')
            ->setMaxResults($limit)
        ;
        $this->leaveOut($query, $without);
        if ($openOnly) {
            $query->andWhere(sprintf('n.%s IS NULL', $n->column('resolvedAt')));
        }
        if (null !== $id) {
            $query->andWhere(sprintf('n.%s = :id', $n->column('id')))->setParameter('id', $id, ParameterType::INTEGER);
        }

        return array_map($this->view(...), $query->executeQuery()->fetchAllAssociative());
    }

    /**
     * @param list<string> $roles
     * @param list<string> $without types left out (muted)
     *
     * @throws Exception
     */
    public function countUnread(string $user, array $roles, array $without = []): int
    {
        $n = $this->map(Notification::class);
        $read = $this->map(NotificationRead::class);

        $query = $this->visible($user, $roles);
        $this->leaveOut($query, $without);

        return (int) $query
            ->select(sprintf('COUNT(n.%s)', $n->column('id')))
            ->andWhere(sprintf('n.%s IS NULL', $n->column('resolvedAt')))
            ->andWhere(sprintf(
                'NOT EXISTS (SELECT 1 FROM %s r WHERE r.%s = n.%s AND r.%s = :user AND r.%s >= n.%s)',
                $read->name,
                $read->column('notification'),
                $n->column('id'),
                $read->column('userIdentifier'),
                $read->column('seenOccurrences'),
                $n->column('renewedOccurrence')
            ))
            ->executeQuery()
            ->fetchOne()
        ;
    }

    /**
     * @throws Exception
     *
     * @return list<string>
     */
    public function mutedTypes(string $user): array
    {
        $mute = $this->map(NotificationMute::class);

        return array_map(strval(...), $this->connection()->fetchFirstColumn(
            sprintf('SELECT %s FROM %s WHERE %s = ?', $mute->column('type'), $mute->name, $mute->column('userIdentifier')),
            [$user]
        ));
    }

    /**
     * @throws Exception
     */
    public function setMuted(string $user, string $type, bool $muted): void
    {
        $mute = $this->map(NotificationMute::class);
        $key = $mute->row(['userIdentifier' => $user, 'type' => $type]);
        $this->connection()->transactional(static function (Connection $connection) use ($mute, $key, $muted): void {
            $connection->delete($mute->name, $key);
            if ($muted) {
                $connection->insert($mute->name, $key);
            }
        });
    }

    /**
     * The caller has to know that the user sees the notification.
     *
     * @throws Exception
     */
    public function markRead(int $id, string $user): void
    {
        $n = $this->map(Notification::class);
        $read = $this->map(NotificationRead::class);
        $row = $this->connection()->fetchAssociative(
            sprintf(
                'SELECT %s, %s FROM %s n LEFT JOIN %s r ON r.%s = n.%s AND r.%s = ? WHERE n.%s = ?',
                $n->select('n', 'occurrences', 'renewedOccurrence'),
                $read->select('r', 'seenOccurrences', 'shownCount'),
                $n->name,
                $read->name,
                $read->column('notification'),
                $n->column('id'),
                $read->column('userIdentifier'),
                $n->column('id')
            ),
            [$user, $id]
        );
        if (false === $row) {
            return;
        }

        $data = [
            'seenOccurrences' => (int) $row['occurrences'],
            'shownCount' => $this->count($row),
            'readAt' => $this->clock->now(),
        ];
        $types = $read->row(['readAt' => Types::DATETIME_IMMUTABLE]);
        $key = ['notification' => $id, 'userIdentifier' => $user];
        if (null === $row['seenoccurrences']) {
            $this->connection()->insert($read->name, $read->row($data + $key), $types);
        } else {
            $this->connection()->update($read->name, $read->row($data), $read->row($key), $types);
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
        $n = $this->map(Notification::class);
        $this->connection()->executeStatement(
            sprintf('UPDATE %s SET %3$s = ? WHERE %2$s = ? AND %3$s IS NULL', $n->name, $n->column('id'), $n->column('resolvedAt')),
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
        return $this->connection()->transactional(function (Connection $connection) use ($before): int {
            $n = $this->map(Notification::class);
            $read = $this->map(NotificationRead::class);
            $recipient = $this->map(NotificationRecipient::class);
            $ids = array_map(intval(...), $connection->fetchFirstColumn(
                sprintf('SELECT %s FROM %s WHERE %s < ?', $n->column('id'), $n->name, $n->column('updatedAt')),
                [$before],
                [Types::DATETIME_IMMUTABLE]
            ));
            foreach (array_chunk($ids, 500) as $chunk) {
                // not left to the database: the foreign keys may be off
                foreach ([[$read, 'notification'], [$recipient, 'notification'], [$n, 'id']] as [$map, $field]) {
                    $connection->executeStatement(sprintf('DELETE FROM %s WHERE %s IN (?)', $map->name, $map->column($field)), [$chunk], [ArrayParameterType::INTEGER]);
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
        $n = $this->map(Notification::class);
        $recipient = $this->map(NotificationRecipient::class);
        $named = sprintf('SELECT 1 FROM %s p WHERE p.%s = n.%s', $recipient->name, $recipient->column('notification'), $n->column('id'));
        $mine = sprintf('EXISTS (%s AND p.%s = :user)', $named, $recipient->column('userIdentifier'));
        $query = $this->connection()->createQueryBuilder()->from($n->name, 'n')->setParameter('user', $user);
        if ([] === $roles) {
            return $query->where($mine);
        }

        return $query
            ->where(sprintf('%s OR (n.%s IN (:roles) AND NOT EXISTS (%s))', $mine, $n->column('role'), $named))
            ->setParameter('roles', $roles, ArrayParameterType::STRING)
        ;
    }

    /**
     * @param list<string> $types
     *
     * @throws Exception
     */
    private function leaveOut(QueryBuilder $query, array $types): void
    {
        if ([] === $types) {
            return;
        }

        $n = $this->map(Notification::class);
        $query->andWhere(sprintf('COALESCE(n.%s, n.%s) NOT IN (:without)', $n->column('type'), $n->column('title')))
            ->setParameter('without', $types, ArrayParameterType::STRING);
    }

    /**
     * @param list<string> $users
     *
     * @throws Exception
     */
    private function writeRecipients(int $id, array $users): void
    {
        $recipient = $this->map(NotificationRecipient::class);
        $this->connection()->delete($recipient->name, $recipient->row(['notification' => $id]));
        foreach ($users as $user) {
            $this->connection()->insert($recipient->name, $recipient->row(['notification' => $id, 'userIdentifier' => $user]));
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
            (array) json_decode((string) $row['routeparams'], true),
            $this->count($row),
            $this->date((string) $row['updatedat']),
            null === $row['resolvedat'] ? null : $this->date((string) $row['resolvedat']),
            $this->isRead($row),
            (string) ($row['type'] ?? $row['title']),
        );
    }

    /**
     * @param array<string, mixed> $row of a notification with the reading of the user
     */
    private function isRead(array $row): bool
    {
        return null !== $row['seenoccurrences'] && (int) $row['seenoccurrences'] >= (int) $row['renewedoccurrence'];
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
        if (null === $row['seenoccurrences']) {
            return $count;
        }
        $since = $count - (int) $row['seenoccurrences'];

        return $this->isRead($row) ? (int) $row['showncount'] + $since : $since;
    }

    /**
     * @throws Exception
     */
    private function date(string $value): DateTimeImmutable
    {
        return $this->connection()->convertToPHPValue($value, Types::DATETIME_IMMUTABLE);
    }

    private function manager(): EntityManagerInterface
    {
        // asking for names does not need an open entity manager
        $manager = $this->registry->getManagerForClass(Notification::class);
        if (!$manager instanceof EntityManagerInterface) {
            throw new LogicException('The entities of the notifications are not mapped.');
        }

        return $manager;
    }

    private function connection(): Connection
    {
        return $this->manager()->getConnection();
    }

    /**
     * @param class-string $class
     *
     * @throws Exception
     */
    private function map(string $class): TableMap
    {
        return $this->maps[$class] ??= TableMap::of($this->manager(), $this->manager()->getClassMetadata($class));
    }
}
