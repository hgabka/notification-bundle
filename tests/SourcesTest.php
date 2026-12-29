<?php

namespace Hgabka\NotificationBundle\Tests;

use Hgabka\CronBundle\Alert\JobAlert;
use Hgabka\CronBundle\Alert\JobAlertEvent;
use Hgabka\CronBundle\Alert\JobRecoveredEvent;
use Hgabka\CronBundle\Job\JobDefinition;
use Hgabka\MediaBundle\Usage\MediaUsage;
use Hgabka\NodeBundle\LinkCheck\BrokenLink;
use Hgabka\NodeBundle\LinkCheck\LinkProblem;
use Hgabka\NodeBundle\LinkCheck\LinksCheckedEvent;
use Hgabka\NotificationBundle\Source\BrokenLinksListener;
use Hgabka\NotificationBundle\Source\CronAlertListener;
use Hgabka\NotificationBundle\Source\MailFailureListener;
use Hgabka\NotificationBundle\Tests\Support\DatabaseTestCase;
use ReflectionClass;
use RuntimeException;
use Symfony\Component\Mailer\Event\FailedMessageEvent;
use Symfony\Component\Mime\RawMessage;

/**
 * @coversNothing
 */
class SourcesTest extends DatabaseTestCase
{
    public function testAJobInTroubleIsToldAndClosedWhenItIsWell(): void
    {
        $listener = new CronAlertListener($this->notifier);
        $listener->onAlert(new JobAlertEvent(new JobAlert(new JobDefinition('links', 'links', '', '@daily', 60, true), JobAlert::OVERDUE)));

        $view = $this->store->find('a', ['ROLE_SUPER_ADMIN'])[0];
        self::assertSame(['hg_notification.source.cron.overdue', ['%job%' => 'links']], [$view->title, $view->params]);

        $listener->onRecovered(new JobRecoveredEvent('links'));
        self::assertSame([], $this->store->find('a', ['ROLE_SUPER_ADMIN']));
    }

    public function testAFailedMailIsToldWithoutTheErrorText(): void
    {
        $listener = new MailFailureListener($this->notifier);
        $listener(new FailedMessageEvent(new RawMessage('x'), new RuntimeException('secret@example.com')));

        self::assertSame('RuntimeException', $this->store->find('a', ['ROLE_SUPER_ADMIN'])[0]->detail);
    }

    public function testBrokenLinksStayReadUntilTheListChanges(): void
    {
        $listener = new BrokenLinksListener($this->notifier, 'ROLE_EDITOR');
        $listener(new LinksCheckedEvent([$this->link('/a')], false));
        $id = $this->store->find('e', ['ROLE_EDITOR'])[0]->id;
        $this->store->markRead($id, 'e');

        // the same list a week later
        $this->clock->modify('+7 days');
        $listener(new LinksCheckedEvent([$this->link('/a')], false));
        $view = $this->store->find('e', ['ROLE_EDITOR'])[0];
        self::assertTrue($view->read);
        self::assertSame(1, $view->count);

        // another link, the same number of them
        $listener(new LinksCheckedEvent([$this->link('/b')], false));
        $view = $this->store->find('e', ['ROLE_EDITOR'])[0];
        self::assertFalse($view->read);
        self::assertSame([1, 1], [$view->count, $view->params['%links%']]);

        $listener(new LinksCheckedEvent([], false));
        self::assertSame([], $this->store->find('e', ['ROLE_EDITOR']));
    }

    private function link(string $url): BrokenLink
    {
        $class = new ReflectionClass(MediaUsage::class);
        $place = $class->newInstanceWithoutConstructor();
        $class->getProperty('type')->setValue($place, 'page');
        $class->getProperty('label')->setValue($place, 'Home');

        return new BrokenLink($place, $url, LinkProblem::cases()[0]);
    }
}
