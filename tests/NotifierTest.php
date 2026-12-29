<?php

namespace Hgabka\NotificationBundle\Tests;

use Hgabka\NotificationBundle\Notify\Notice;
use Hgabka\NotificationBundle\Notify\Notifier;
use Hgabka\NotificationBundle\Notify\Severity;
use Hgabka\NotificationBundle\Store\NotificationView;
use Hgabka\NotificationBundle\Tests\Support\DatabaseTestCase;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * @coversNothing
 */
class NotifierTest extends DatabaseTestCase
{
    public function testARoleNotificationIsSeenByThoseWithTheRole(): void
    {
        $this->notifier->notify(new Notice('links', 'Broken links', role: 'ROLE_EDITOR', params: ['%n%' => 3], route: 'r', routeParameters: ['id' => 1]));
        $this->notifier->notify(new Notice('cron', 'Cron'));

        self::assertSame(['Broken links'], $this->titles('editor', ['ROLE_EDITOR']));
        // without a role it is the default one
        self::assertSame(['Cron'], $this->titles('root', ['ROLE_SUPER_ADMIN']));
        self::assertSame([], $this->titles('nobody', ['ROLE_USER']));
        self::assertSame([], $this->titles('nobody', []));

        $view = $this->store->find('editor', ['ROLE_EDITOR'])[0];
        self::assertSame(['%n%' => 3], $view->params);
        self::assertSame(['r', ['id' => 1]], [$view->route, $view->routeParameters]);
    }

    public function testANamedNotificationIsSeenOnlyByTheNamed(): void
    {
        $this->notifier->notify(new Notice('p1', 'Application', role: 'ROLE_EDITOR', recipients: [new InMemoryUser('anna', null), 'bela', 'bela']));

        self::assertSame(['Application'], $this->titles('anna', []));
        self::assertSame(['Application'], $this->titles('bela', ['ROLE_EDITOR']));
        self::assertSame([], $this->titles('carl', ['ROLE_EDITOR', 'ROLE_SUPER_ADMIN']));
        self::assertSame(1, $this->store->countUnread('anna', []));

        $this->notifier->setRecipients('p1', ['carl']);
        self::assertSame([], $this->titles('anna', []));
        self::assertSame(['Application'], $this->titles('carl', []));

        // nobody is assigned any more: the fallback role
        $this->notifier->setRecipients('p1', [], 'ROLE_EDITOR');
        self::assertSame(['Application'], $this->titles('dora', ['ROLE_EDITOR']));
    }

    public function testASecondNoticeCountsAndTheReadingIsPerUser(): void
    {
        $this->notifier->notify(new Notice('cron', 'Cron', severity: Severity::Warning));
        $id = $this->view('a')->id;
        $this->store->markRead($id, 'a');
        $this->store->markRead($id, 'a');

        self::assertSame(0, $this->store->countUnread('a', ['ROLE_SUPER_ADMIN']));
        self::assertSame(1, $this->store->countUnread('b', ['ROLE_SUPER_ADMIN']));

        // the same trouble within a day stays read
        $this->clock->modify('+1 hour');
        $this->notifier->notify(new Notice('cron', 'Cron', severity: Severity::Warning));
        self::assertSame(2, $this->view('a')->count);
        self::assertTrue($this->view('a')->read);

        // worse
        $this->notifier->notify(new Notice('cron', 'Cron', severity: Severity::Error));
        self::assertFalse($this->view('a')->read);

        // still there the next day
        $this->store->markRead($id, 'a');
        $this->clock->modify('+25 hours');
        $this->notifier->notify(new Notice('cron', 'Cron', severity: Severity::Error));
        self::assertFalse($this->view('a')->read);

        // an event
        $this->store->markRead($id, 'a');
        $this->notifier->notify(new Notice('cron', 'Cron', severity: Severity::Error, renew: true));
        self::assertFalse($this->view('a')->read);
        // only what came since the reading; b has read nothing
        self::assertSame(1, $this->view('a')->count);
        self::assertSame(5, $this->view('b')->count);
    }

    public function testTheCountIsWhatCameSinceTheReading(): void
    {
        $event = new Notice('p', 'New: %count%', renew: true);
        for ($i = 0; $i < 3; ++$i) {
            $this->notifier->notify($event);
        }
        $id = $this->view('a')->id;
        $this->store->markRead($id, 'a');
        // a read one keeps its number, reading again does not change it
        $this->store->markRead($id, 'a');
        self::assertSame(3, $this->view('a')->count);

        $this->notifier->notify($event);
        self::assertSame(1, $this->view('a')->count);
        self::assertFalse($this->view('a')->read);
        $this->notifier->notify($event);
        self::assertSame(2, $this->view('a')->count);
        self::assertSame(5, $this->view('b')->count);

        $this->store->markRead($id, 'a');
        self::assertSame(2, $this->view('a')->count);
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM hg_notification_read'));
    }

    public function testAResolvedMatterLeavesTheBellAndTheNextOneIsNew(): void
    {
        $this->notifier->notify(new Notice('cron', 'Cron'));
        $this->notifier->resolve('cron');

        self::assertSame([], $this->titles('a', ['ROLE_SUPER_ADMIN']));
        self::assertSame(0, $this->store->countUnread('a', ['ROLE_SUPER_ADMIN']));
        self::assertNotNull($this->store->find('a', ['ROLE_SUPER_ADMIN'], false)[0]->resolvedAt);

        $this->notifier->notify(new Notice('cron', 'Cron'));
        self::assertSame(1, $this->view('a')->count);
        self::assertCount(2, $this->store->find('a', ['ROLE_SUPER_ADMIN'], false));
    }

    public function testMarkAllReadAndPrune(): void
    {
        $this->notifier->notify(new Notice('a', 'A', recipients: ['u']));
        $this->notifier->notify(new Notice('b', 'B', recipients: ['u']));
        $this->store->markAllRead('u', []);
        self::assertSame(0, $this->store->countUnread('u', []));

        $this->clock->modify('+100 days');
        $this->notifier->notify(new Notice('b', 'B', recipients: ['u']));

        self::assertSame(1, $this->store->prune($this->clock->now()->modify('-90 days')));
        self::assertSame(['B'], $this->titles('u', []));
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM hg_notification_recipient'));
    }

    public function testAFailureDoesNotReachTheCaller(): void
    {
        $this->connection->executeStatement('DROP TABLE hg_notification');

        new Notifier($this->store, 'ROLE_X')->notify(new Notice('a', 'A'));
        $this->notifier->resolve('a');
        $this->addToAssertionCount(1);
    }

    /**
     * @param list<string> $roles
     *
     * @return list<string>
     */
    private function titles(string $user, array $roles): array
    {
        return array_map(static fn (NotificationView $view): string => $view->title, $this->store->find($user, $roles));
    }

    private function view(string $user): NotificationView
    {
        return $this->store->find($user, ['ROLE_SUPER_ADMIN'])[0];
    }
}
