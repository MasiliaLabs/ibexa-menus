<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Cache;

use LogicException;
use Masilia\Contracts\IbexaMenus\MenuResolver;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\ResolvedItem;
use Masilia\Contracts\IbexaMenus\Value\ResolvedMenu;
use Masilia\IbexaMenus\Cache\IbexaMenuCacheInvalidator;
use Masilia\IbexaMenus\Cache\MenuCache;
use Masilia\IbexaMenus\Cache\MenuCacheKey;
use Masilia\IbexaMenus\Cache\MenuCacheTags;
use Masilia\IbexaMenus\Resolver\ResolverContext;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

final class MenuCacheTest extends TestCase
{
    private TagAwareAdapter $pool;

    /** @var array{languages: list<string>, siteAccess: ?string, userId: ?int, ttl: int} */
    private array $visitor = ['languages' => ['fre-FR'], 'siteAccess' => 'site_fr', 'userId' => null, 'ttl' => 3600];

    private int $resolved = 0;

    private ?ResolvedMenu $answer;

    protected function setUp(): void
    {
        $this->pool = new TagAwareAdapter(new ArrayAdapter());
        $this->answer = $this->menu();
        $this->resolved = 0;
    }

    private function menu(int $id = 7, int $contentId = 5): ResolvedMenu
    {
        return new ResolvedMenu($id, 'Main', [
            new ResolvedItem(1, ItemKind::Container, 'Group', 'Group', null, null, [], [
                new ResolvedItem(2, ItemKind::Content, 'location-105', 'Five', 'https://x/5', null, ['contentId' => $contentId, 'locationId' => 105, 'locationPath' => '/1/2/62/105/']),
            ]),
        ]);
    }

    private function cache(): MenuCache
    {
        $inner = new readonly class($this) implements MenuResolver {
            public function __construct(private MenuCacheTest $test)
            {
            }

            public function resolve(string $type, int $rootLocationId): ?ResolvedMenu
            {
                return $this->test->answer();
            }

            public function resolveCurrent(string $type): ?ResolvedMenu
            {
                return $this->test->answer();
            }
        };
        $visitor = &$this->visitor;
        $context = new class($visitor) implements ResolverContext {
            /** @param array{languages: list<string>, siteAccess: ?string, userId: ?int, ttl: int} $visitor */
            public function __construct(private array &$visitor)
            {
            }

            public function languages(): array
            {
                return $this->visitor['languages'];
            }

            public function siteAccess(): ?string
            {
                return $this->visitor['siteAccess'];
            }

            public function rootLocationId(): ?int
            {
                return 62;
            }

            public function userId(): ?int
            {
                return $this->visitor['userId'];
            }

            public function cacheTtl(): int
            {
                return $this->visitor['ttl'];
            }
        };

        return new MenuCache($inner, $this->pool, $context, $this->tags());
    }

    private function tags(): MenuCacheTags
    {
        return new MenuCacheTags('ibx-', ['content' => 'c-%s', 'location' => 'l-%s', 'location_path' => 'lp-%s']);
    }

    /** @internal for the fake resolver */
    public function answer(): ?ResolvedMenu
    {
        ++$this->resolved;

        return $this->answer;
    }

    public function testTheSecondResolveDoesNotAskTheResolver(): void
    {
        $cache = $this->cache();

        $first = $cache->resolve('main', 62);
        $second = $cache->resolve('main', 62);

        self::assertSame(1, $this->resolved);
        self::assertEquals($first, $second);
    }

    public function testTheMenuOfTheCurrentSiteaccessIsKeptToo(): void
    {
        $cache = $this->cache();

        $first = $cache->resolveCurrent('main');
        $second = $cache->resolveCurrent('main');

        self::assertSame(1, $this->resolved);
        self::assertEquals($first, $second);
    }

    public function testTheKeyOfTheCurrentMenuSeparatesSiteaccessesLanguagesUsersAndTypes(): void
    {
        $keys = [
            MenuCacheKey::forCurrent('main', 'site_fr', ['fre-FR'], null),
            MenuCacheKey::forCurrent('menu_footer', 'site_fr', ['fre-FR'], null),
            MenuCacheKey::forCurrent('main', 'site_ar', ['fre-FR'], null),
            MenuCacheKey::forCurrent('main', 'site_fr', ['ara-SA'], null),
            MenuCacheKey::forCurrent('main', 'site_fr', ['fre-FR'], 14),
        ];

        self::assertCount(5, array_unique($keys));
        self::assertNotSame(MenuCacheKey::for('main', 62, 'site_fr', ['fre-FR'], null), $keys[0], 'The menu by root and the menu of the siteaccess do not share an entry.');
    }

    public function testAnEmptyAnswerIsCachedToo(): void
    {
        $this->answer = null;
        $cache = $this->cache();

        self::assertNull($cache->resolve('main', 62));
        self::assertNull($cache->resolve('main', 62));
        self::assertSame(1, $this->resolved);
    }

    public function testTheKeySeparatesUsersSiteaccessesLanguagesTypesAndSites(): void
    {
        $base = MenuCacheKey::for('main', 62, 'site_fr', ['fre-FR'], null);

        self::assertNotSame($base, MenuCacheKey::for('main', 62, 'site_fr', ['fre-FR'], 12));
        self::assertNotSame(MenuCacheKey::for('main', 62, 'site_fr', ['fre-FR'], 12), MenuCacheKey::for('main', 62, 'site_fr', ['fre-FR'], 13));
        self::assertNotSame($base, MenuCacheKey::for('main', 62, 'site', ['fre-FR'], null));
        self::assertNotSame($base, MenuCacheKey::for('main', 62, 'site_fr', ['eng-GB', 'fre-FR'], null));
        self::assertNotSame(MenuCacheKey::for('main', 62, 'site_fr', ['eng-GB', 'fre-FR'], null), MenuCacheKey::for('main', 62, 'site_fr', ['fre-FR', 'eng-GB'], null), 'The order of the languages is the priority.');
        self::assertNotSame($base, MenuCacheKey::for('menu_footer', 62, 'site_fr', ['fre-FR'], null));
        self::assertNotSame($base, MenuCacheKey::for('main', 313, 'site_fr', ['fre-FR'], null));
        self::assertDoesNotMatchRegularExpression('/[{}()\/\\\\@:]/', MenuCacheKey::for('a/b:c{d}', 1, 'x@y', [], 3), 'A key holds none of the reserved characters.');
    }

    public function testAnotherUserDoesNotGetTheMenuOfTheFirst(): void
    {
        $cache = $this->cache();
        $cache->resolve('main', 62);
        $this->visitor['userId'] = 12;
        $cache->resolve('main', 62);
        $this->visitor['userId'] = null;
        $cache->resolve('main', 62);

        self::assertSame(2, $this->resolved, 'The anonymous menu is shared, the one of the user is its own.');
    }

    public function testTheEntryCarriesTheTagsOfTheRepository(): void
    {
        self::assertEqualsCanonicalizing(
            ['masilia-menus', 'masilia-menu-7', 'ibx-c-5', 'ibx-l-105', 'ibx-lp-1', 'ibx-lp-2', 'ibx-lp-62', 'ibx-lp-105'],
            $this->tags()->forMenu($this->menu()),
        );
        self::assertSame(['masilia-menus'], $this->tags()->forMenu(null));
    }

    public function testWhenIbexaInvalidatesAContentTheMenuIsResolvedAgain(): void
    {
        $cache = $this->cache();
        $cache->resolve('main', 62);

        $this->pool->invalidateTags(['ibx-c-5']);
        $cache->resolve('main', 62);

        self::assertSame(2, $this->resolved);
    }

    public function testWhenALocationOfThePathMovesTheMenuIsResolvedAgain(): void
    {
        $cache = $this->cache();
        $cache->resolve('main', 62);

        $this->pool->invalidateTags(['ibx-lp-62']);
        $cache->resolve('main', 62);

        self::assertSame(2, $this->resolved);
    }

    public function testWhenTheMenuChangesOnlyThatMenuIsResolvedAgain(): void
    {
        $cache = $this->cache();
        $cache->resolve('main', 62);
        $invalidator = new IbexaMenuCacheInvalidator($this->pool);

        $invalidator->menuChanged(8);
        $cache->resolve('main', 62);
        self::assertSame(1, $this->resolved, 'Another menu changed.');

        $invalidator->menuChanged(7);
        $cache->resolve('main', 62);
        self::assertSame(2, $this->resolved);
    }

    public function testWhenMenusAreCreatedOrDeletedEverythingIsResolvedAgainEvenAnEmptyAnswer(): void
    {
        $this->answer = null;
        $cache = $this->cache();
        $cache->resolve('main', 62);

        $this->answer = $this->menu();
        (new IbexaMenuCacheInvalidator($this->pool))->menusChanged();

        self::assertNotNull($cache->resolve('main', 62));
    }

    public function testAnUnknownRepositoryPatternIsAnError(): void
    {
        $this->expectException(LogicException::class);

        (new MenuCacheTags('ibx-', []))->forMenu($this->menu());
    }

    public function testWithoutATtlNothingIsKept(): void
    {
        $this->visitor['ttl'] = 0;
        $cache = $this->cache();

        $cache->resolve('main', 62);
        $cache->resolve('main', 62);

        self::assertSame(2, $this->resolved);
    }
}
