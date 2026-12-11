<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Tree;

use Masilia\IbexaMenus\Tree\UrlPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UrlPolicyTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function allowed(): iterable
    {
        foreach (['', ' ', '/', '/a/b?c=1', '/a//b', '#top', '#/x', 'https://example.org', 'HTTP://x', 'mailto:a@b.c', 'tel:+3312'] as $url) {
            yield $url === '' ? '(empty)' : $url => [$url];
        }
    }

    /** @return iterable<string, array{string}> */
    public static function refused(): iterable
    {
        foreach (['javascript:alert(1)', 'data:text/html,x', "java\tscript:alert(1)", 'ftp://x', 'example.org', 'a b', 'vbscript:x', '//evil.test', '//evil.test/path', '//', '///evil.test', '/\\evil.test', '/\\', ' //evil.test'] as $url) {
            yield $url => [$url];
        }
    }

    #[DataProvider('allowed')]
    public function testAllowed(string $url): void
    {
        self::assertTrue((new UrlPolicy())->isAllowed($url));
    }

    #[DataProvider('refused')]
    public function testRefusedBecauseItRunsAScriptHidesItsSchemeOrIsAnotherHostWrittenAsAPath(string $url): void
    {
        self::assertFalse((new UrlPolicy())->isAllowed($url));
    }
}
