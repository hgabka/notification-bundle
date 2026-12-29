<?php

namespace Hgabka\NotificationBundle\Tests;

use Hgabka\NotificationBundle\Source\MessengerFailureListener;
use Hgabka\NotificationBundle\Tests\Support\DatabaseTestCase;
use RuntimeException;
use stdClass;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Exception\HandlerFailedException;

/**
 * @coversNothing
 */
class MessengerFailureListenerTest extends DatabaseTestCase
{
    public function testOnlyAFinalFailureIsToldWithoutTheTextOfTheError(): void
    {
        $envelope = new Envelope(new stdClass());
        $error = new HandlerFailedException($envelope, [new RuntimeException('secret@example.com')]);
        $listener = new MessengerFailureListener($this->notifier);

        $retried = new WorkerMessageFailedEvent($envelope, 'async', $error);
        $retried->setForRetry();
        $listener($retried);
        self::assertSame([], $this->store->find('a', ['ROLE_SUPER_ADMIN']));

        $listener(new WorkerMessageFailedEvent($envelope, 'async', $error));
        $listener(new WorkerMessageFailedEvent($envelope, 'async', $error));

        $view = $this->store->find('a', ['ROLE_SUPER_ADMIN'])[0];
        self::assertSame(['%message%' => 'stdClass'], $view->params);
        self::assertSame(2, $view->count);
        self::assertStringNotContainsString('secret', (string) $view->detail);
    }
}
