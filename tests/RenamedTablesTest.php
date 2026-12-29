<?php

namespace Hgabka\NotificationBundle\Tests;

use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Events;
use Hgabka\NotificationBundle\Notify\Notice;
use Hgabka\NotificationBundle\Tests\Support\DatabaseTestCase;

/**
 * A project may prefix its tables: the store has to follow.
 *
 * @coversNothing
 */
class RenamedTablesTest extends DatabaseTestCase
{
    public function testEveryOperationUsesTheNamesOfDoctrine(): void
    {
        $this->notifier->notify(new Notice(key: 'a', title: 't'));
        $this->notifier->notify(new Notice(key: 'a', title: 't'));
        $this->notifier->notify(new Notice(key: 'b', title: 't', recipients: ['anna']));
        $this->notifier->setRecipients('b', ['anna']);

        self::assertSame(2, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM app_hg_notification'));
        self::assertSame(2, $this->store->countUnread('anna', ['ROLE_SUPER_ADMIN']));

        $this->store->markAllRead('anna', ['ROLE_SUPER_ADMIN']);
        self::assertSame(0, $this->store->countUnread('anna', ['ROLE_SUPER_ADMIN']));
        self::assertSame(2, $this->store->find('anna', ['ROLE_SUPER_ADMIN'])[1]->count);

        $this->notifier->resolve('a');
        $this->store->resolveById($this->store->find('anna', [])[0]->id);
        self::assertSame([], $this->store->find('anna', ['ROLE_SUPER_ADMIN']));
        self::assertSame(2, $this->store->prune($this->clock->now()->modify('+1 day')));
        $this->store->setMuted('anna', 't', true);
        self::assertSame(['t'], $this->store->mutedTypes('anna'));
    }

    protected function customize(EntityManager $manager): void
    {
        $manager->getEventManager()->addEventListener(Events::loadClassMetadata, new class {
            public function loadClassMetadata(LoadClassMetadataEventArgs $args): void
            {
                $metadata = $args->getClassMetadata();
                $metadata->setPrimaryTable(['name' => 'app_' . $metadata->getTableName()]);
            }
        });
    }
}
