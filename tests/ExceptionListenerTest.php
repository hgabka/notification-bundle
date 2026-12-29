<?php

namespace Hgabka\NotificationBundle\Tests;

use Hgabka\NotificationBundle\Source\ExceptionListener;
use Hgabka\NotificationBundle\Tests\Support\DatabaseTestCase;
use RuntimeException;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Throwable;

/**
 * @coversNothing
 */
class ExceptionListenerTest extends DatabaseTestCase
{
    public function testTheFaultsOfTheServerAreToldOncePerPlace(): void
    {
        $listener = new ExceptionListener($this->notifier, 'ROLE_DEV');
        $error = new RuntimeException('secret@example.com');

        $this->fire($listener, $error);
        $this->fire($listener, $error);
        $this->fire($listener, new ServiceUnavailableHttpException());
        $this->fire($listener, new NotFoundHttpException());
        $this->fire($listener, new AccessDeniedException());
        $this->fire($listener, new BadRequestException());

        $views = $this->store->find('a', ['ROLE_DEV']);
        self::assertCount(2, $views);
        $view = array_values(array_filter($views, static fn ($v) => 'RuntimeException' === $v->params['%exception%']))[0];
        self::assertSame(2, $view->count);
        self::assertSame('ExceptionListenerTest.php:' . $error->getLine(), $view->detail);
    }

    public function testNamedUsersOnly(): void
    {
        $this->fire(new ExceptionListener($this->notifier, 'ROLE_DEV', ['anna']), new RuntimeException());

        self::assertCount(1, $this->store->find('anna', []));
        self::assertSame([], $this->store->find('bela', ['ROLE_DEV']));
    }

    private function fire(ExceptionListener $listener, Throwable $error): void
    {
        $listener(new ExceptionEvent($this->createStub(HttpKernelInterface::class), new Request(), HttpKernelInterface::MAIN_REQUEST, $error));
    }
}
