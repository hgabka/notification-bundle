<?php

namespace Hgabka\NotificationBundle\Tests;

use DateTimeImmutable;
use Hgabka\NotificationBundle\Twig\NotificationExtension;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * @coversNothing
 */
class DateTest extends TestCase
{
    public function testTheMonthIsWrittenOut(): void
    {
        $extension = new ReflectionClass(NotificationExtension::class)->newInstanceWithoutConstructor();
        $date = new DateTimeImmutable('2026-12-01 10:05');

        self::assertStringStartsWith('2026. december 1.', $extension->date($date, 'hu'));
        self::assertStringContainsString('10:05', $extension->date($date, 'hu'));
        self::assertStringStartsWith('December 1, 2026', $extension->date($date, 'en'));
    }
}
