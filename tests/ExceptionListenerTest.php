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

    public function testLinksToTheLogRowOfTheLoggerBundle(): void
    {
        $request = new Request(attributes: ['_hg_exception_log_id' => 32]);
        $this->fire(new ExceptionListener($this->notifier, 'ROLE_DEV'), new RuntimeException(), $request);

        $view = $this->store->find('a', ['ROLE_DEV'])[0];
        self::assertSame('admin_hgabka_logger_notify_show', $view->route);
        self::assertSame(['id' => 32], $view->routeParameters);
        self::assertNull($view->withoutRoute()->route);
        self::assertSame($view->title, $view->withoutRoute()->title);
    }

    private function fire(ExceptionListener $listener, Throwable $error, ?Request $request = null): void
    {
        $listener(new ExceptionEvent($this->createStub(HttpKernelInterface::class), $request ?? new Request(), HttpKernelInterface::MAIN_REQUEST, $error));
    }
}
