<?php

namespace Hgabka\NotificationBundle\Tests;

use Hgabka\NotificationBundle\Notify\Notice;
use Hgabka\NotificationBundle\Tests\Support\DatabaseTestCase;
use Hgabka\NotificationBundle\Type\NotificationType;
use Hgabka\NotificationBundle\Type\NotificationTypeProviderInterface;
use Hgabka\NotificationBundle\Type\NotificationTypes;

/**
 * @coversNothing
 */
class MuteTest extends DatabaseTestCase
{
    public function testAMutedTypeLeavesTheBellOfThatUserOnly(): void
    {
        $this->notifier->notify(new Notice('project.1', 'Application', recipients: ['anna', 'bela'], type: 'applications'));
        $this->notifier->notify(new Notice('project.2', 'Application', recipients: ['anna'], type: 'applications'));
        // without a type the title is the type
        $this->notifier->notify(new Notice('x', 'Other', recipients: ['anna']));

        $this->store->setMuted('anna', 'applications', true);
        $this->store->setMuted('anna', 'applications', true);
        $muted = $this->store->mutedTypes('anna');

        self::assertSame(['applications'], $muted);
        self::assertSame(1, $this->store->countUnread('anna', [], $muted));
        self::assertCount(1, $this->store->find('anna', [], without: $muted));
        self::assertCount(3, $this->store->find('anna', []));
        self::assertSame(1, $this->store->countUnread('bela', [], $this->store->mutedTypes('bela')));

        $this->store->setMuted('anna', 'Other', true);
        self::assertSame(0, $this->store->countUnread('anna', [], $this->store->mutedTypes('anna')));

        $this->store->setMuted('anna', 'applications', false);
        self::assertSame(2, $this->store->countUnread('anna', [], $this->store->mutedTypes('anna')));
    }

    public function testWhatMayNotBeMutedIsStillTold(): void
    {
        $this->store->setMuted('anna', 'security', true);

        $types = $this->types();

        self::assertSame([], $types->muted('anna'));
        self::assertSame(['security'], $types->unmutable());
    }

    public function testTheSettingsOfferWhatIsMeantForTheUser(): void
    {
        $this->notifier->notify(new Notice('n', 'Named', recipients: ['anna']));
        $this->store->setMuted('anna', 'old', true);

        $offered = $this->types()->offered('anna', ['ROLE_EDITOR']);

        self::assertSame(['links', 'security', 'Named', 'old'], array_keys($offered));
        self::assertTrue($offered['old']['muted']);
        self::assertSame('Named', $offered['Named']['example']?->title);
        self::assertSame(['cron', 'security'], array_keys($this->types()->offered('root', ['ROLE_SUPER_ADMIN'])));
    }

    private function types(): NotificationTypes
    {
        $provider = new class implements NotificationTypeProviderInterface {
            public function types(): iterable
            {
                yield new NotificationType('security', 'Security', mutable: false);
                yield new NotificationType('applications', 'Applications', role: 'ROLE_HR');
            }
        };

        return new NotificationTypes($this->store, [$provider], ['cron' => ['role' => null, 'users' => []], 'links' => ['role' => 'ROLE_EDITOR', 'users' => []]]);
    }
}
