<?php

namespace Hgabka\NotificationBundle\Tests\Support;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use Hgabka\NotificationBundle\Notify\Notifier;
use Hgabka\NotificationBundle\Store\NotificationStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * The real schema of the entities in an in memory database.
 */
abstract class DatabaseTestCase extends TestCase
{
    protected Connection $connection;

    protected MockClock $clock;

    protected NotificationStore $store;

    protected Notifier $notifier;

    protected function setUp(): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('The pdo_sqlite extension is needed.');
        }

        $config = ORMSetup::createAttributeMetadataConfig([__DIR__ . '/../../src/Entity'], true);
        $config->enableNativeLazyObjects(true);
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config);
        $manager = new EntityManager($this->connection, $config);
        $this->customize($manager);
        new SchemaTool($manager)->createSchema($manager->getMetadataFactory()->getAllMetadata());

        $this->clock = new MockClock('2026-05-01 10:00:00');
        $registry = self::createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($manager);
        $this->store = new NotificationStore($registry, $this->clock);
        $this->notifier = new Notifier($this->store, 'ROLE_SUPER_ADMIN');
    }

    protected function customize(EntityManager $manager): void
    {
    }
}
