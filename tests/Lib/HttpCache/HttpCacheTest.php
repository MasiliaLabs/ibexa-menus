<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\HttpCache;

use FOS\HttpCache\ResponseTagger;
use Ibexa\Contracts\HttpCache\PurgeClient\PurgeClientInterface;
use Masilia\Contracts\IbexaMenus\MenuResolver;
use Masilia\Contracts\IbexaMenus\Value\ResolvedMenu;
use Masilia\IbexaMenus\Cache\MenuCacheInvalidator;
use Masilia\IbexaMenus\HttpCache\PurgingMenuCacheInvalidator;
use Masilia\IbexaMenus\HttpCache\TaggingMenuResolver;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;

final class HttpCacheTest extends TestCase
{
    public function testThePageIsTaggedWithTheMenuItShows(): void
    {
        $tagger = new ResponseTagger();
        $inner = $this->createStub(MenuResolver::class);
        $inner->method('resolve')->willReturn(new ResolvedMenu(7, 'Main', []));

        $menu = (new TaggingMenuResolver($inner, $tagger))->resolve('main', 62);

        self::assertSame(7, $menu?->menuId);
        self::assertSame('masilia-menu-7,masilia-menus', $tagger->getTagsHeaderValue(), 'A more specific menu can be made later: the page goes with all the menus.');
    }

    public function testThePageOfTheCurrentSiteaccessIsTaggedTheSame(): void
    {
        $tagger = new ResponseTagger();
        $inner = $this->createStub(MenuResolver::class);
        $inner->method('resolveCurrent')->willReturn(new ResolvedMenu(7, 'Main', []));

        $menu = (new TaggingMenuResolver($inner, $tagger))->resolveCurrent('main');

        self::assertSame(7, $menu?->menuId);
        self::assertSame('masilia-menu-7,masilia-menus', $tagger->getTagsHeaderValue());
    }

    public function testAPageOfASiteWithoutMenuIsTaggedForTheDayItGetsOne(): void
    {
        $tagger = new ResponseTagger();
        $inner = $this->createStub(MenuResolver::class);
        $inner->method('resolve')->willReturn(null);

        self::assertNull((new TaggingMenuResolver($inner, $tagger))->resolve('main', 62));
        self::assertSame('masilia-menus', $tagger->getTagsHeaderValue());
    }

    public function testAChangeOfAMenuPurgesItsPagesAfterTheCachePool(): void
    {
        $calls = [];
        $inner = $this->createStub(MenuCacheInvalidator::class);
        $inner->method('menuChanged')->willReturnCallback(static function (int $id) use (&$calls): void {
            $calls[] = 'pool:'.$id;
        });
        $inner->method('menusChanged')->willReturnCallback(static function () use (&$calls): void {
            $calls[] = 'pool:all';
        });
        $client = new class($calls) implements PurgeClientInterface {
            /** @param list<string> $calls */
            public function __construct(private array &$calls)
            {
            }

            public function purge(array $tags): void
            {
                $this->calls[] = 'http:'.implode(',', $tags);
            }

            public function purgeAll(): void
            {
                $this->calls[] = 'http:everything';
            }
        };
        $invalidator = new PurgingMenuCacheInvalidator($inner, $client, new class extends AbstractLogger {
            public function log($level, Stringable|string $message, array $context = []): void
            {
            }
        });

        $invalidator->menuChanged(7);
        $invalidator->menusChanged();

        self::assertSame(['pool:7', 'http:masilia-menu-7', 'pool:all', 'http:masilia-menus'], $calls);
    }

    public function testAProxyThatDoesNotAnswerIsLoggedAndDoesNotBreakTheSave(): void
    {
        $client = $this->createStub(PurgeClientInterface::class);
        $client->method('purge')->willThrowException(new RuntimeException('connection refused'));
        $logged = [];
        $logger = new class($logged) extends AbstractLogger {
            /** @param list<string> $logged */
            public function __construct(private array &$logged)
            {
            }

            public function log($level, Stringable|string $message, array $context = []): void
            {
                $this->logged[] = $level.':'.($context['message'] ?? '');
            }
        };

        (new PurgingMenuCacheInvalidator($this->createStub(MenuCacheInvalidator::class), $client, $logger))->menuChanged(7);

        self::assertSame(['error:connection refused'], $logged);
    }
}
