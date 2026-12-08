<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Cache;

use LogicException;
use Masilia\Contracts\IbexaMenus\Value\ResolvedItem;
use Masilia\Contracts\IbexaMenus\Value\ResolvedMenu;

/**
 * The tags of a cached menu. Those of the repository (`ibx-c-*` for a content, `ibx-l-*` for a location, `ibx-lp-*` for a location and
 * what is below it) are invalidated by Ibexa itself when a content or a location changes, so the menu follows them without a listener.
 * The tags of the package are for what the package changes.
 *
 * @internal
 */
final readonly class MenuCacheTags
{
    public const string ALL_MENUS = 'masilia-menus';

    /**
     * @param string                $prefix   the prefix of the tags of Ibexa (`ibexa.core.persistence.cache.tag_prefix`)
     * @param array<string, string> $patterns the patterns of those tags (`ibexa.core.persistence.cache.tag_patterns`), "content" => "c-%s"
     */
    public function __construct(private string $prefix, private array $patterns)
    {
    }

    public static function menu(int $menuId): string
    {
        return 'masilia-menu-'.$menuId;
    }

    /** @return list<string> */
    public function forMenu(?ResolvedMenu $menu): array
    {
        // A site without a menu is cached too, and it is stale as soon as a menu is created.
        $tags = [self::ALL_MENUS];
        if ($menu === null) {
            return $tags;
        }

        $tags[] = self::menu($menu->menuId);
        $this->collect($menu->items, $tags);

        return array_values(array_unique($tags));
    }

    /**
     * @param list<ResolvedItem> $items
     * @param list<string>       $tags
     */
    private function collect(array $items, array &$tags): void
    {
        foreach ($items as $item) {
            $contentId = $item->extras['contentId'] ?? null;
            if (\is_int($contentId)) {
                $tags[] = $this->repositoryTag('content', $contentId);
            }
            $locationId = $item->extras['locationId'] ?? null;
            if (\is_int($locationId)) {
                $tags[] = $this->repositoryTag('location', $locationId);
            }
            $path = $item->extras['locationPath'] ?? null;
            if (\is_string($path)) {
                // The tag of each location of the path: the item is stale when one of them is moved, hidden or trashed.
                foreach (explode('/', trim($path, '/')) as $id) {
                    if ($id !== '' && ctype_digit($id)) {
                        $tags[] = $this->repositoryTag('location_path', (int) $id);
                    }
                }
            }
            $this->collect($item->children, $tags);
        }
    }

    private function repositoryTag(string $pattern, int $id): string
    {
        // A pattern that Ibexa renamed would make the menu never stale: it is an error, not a tag that matches nothing.
        $format = $this->patterns[$pattern] ?? throw new LogicException(sprintf('Ibexa has no cache tag pattern "%s".', $pattern));

        return $this->prefix.sprintf($format, $id);
    }
}
