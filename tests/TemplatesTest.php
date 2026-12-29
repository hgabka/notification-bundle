<?php

namespace Hgabka\NotificationBundle\Tests;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * @coversNothing
 */
class TemplatesTest extends TestCase
{
    /**
     * The bell is put into the header by this piece of the Sonata layout: an upgrade must not change it unnoticed.
     */
    public function testTheSonataHeaderStillHasThePlaceOfTheBell(): void
    {
        $layout = (string) file_get_contents(__DIR__ . '/../vendor/sonata-project/admin-bundle/src/Resources/views/standard_layout.html.twig');

        self::assertStringContainsString('{% block sonata_top_nav_menu %}', $layout);
        self::assertSame(1, substr_count($layout, '<ul class="nav navbar-nav">'));
    }

    public function testTheTranslationsHaveTheSameKeys(): void
    {
        $keys = static function (string $locale): array {
            $flat = [];
            $walk = static function (array $data, string $prefix) use (&$walk, &$flat): void {
                foreach ($data as $key => $value) {
                    is_array($value) ? $walk($value, $prefix . $key . '.') : $flat[] = $prefix . $key;
                }
            };
            $walk(Yaml::parseFile(__DIR__ . "/../translations/messages.$locale.yaml"), '');

            return $flat;
        };

        self::assertSame($keys('hu'), $keys('en'));
    }
}
