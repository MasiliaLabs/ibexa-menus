<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Support;

use Ibexa\Core\Base\Exceptions\NotFoundException;
use Ibexa\Core\Base\Exceptions\UnauthorizedException;
use Masilia\IbexaMenus\Api\ContentTree;
use Masilia\IbexaMenus\Api\ContentTreeNode;
use Masilia\IbexaMenus\Api\ContentTreePage;

/** A tree of locations kept in memory: `$children` maps a location id to its children; ids in `$forbidden` cannot be read. */
final readonly class FakeContentTree implements ContentTree
{
    /**
     * @param array<int, list<ContentTreeNode>> $children
     * @param list<int>                         $forbidden
     */
    public function __construct(private array $children, private int $treeRoot = 2, private array $forbidden = [])
    {
    }

    public function startLocation(?int $rootLocationId): int
    {
        return $rootLocationId ?? $this->treeRoot;
    }

    public function page(int $locationId, int $offset, int $limit): ContentTreePage
    {
        if (\in_array($locationId, $this->forbidden, true)) {
            throw new UnauthorizedException('content', 'read');
        }
        if (!isset($this->children[$locationId])) {
            throw new NotFoundException('location', $locationId);
        }
        $all = $this->children[$locationId];
        $window = \array_slice($all, $offset, $limit);

        return new ContentTreePage(new ContentTreeNode($locationId, 1000 + $locationId, 'Location '.$locationId, 'folder', true, false, false), $window, \count($all), $offset, \count($window));
    }

    public function search(int $locationId, string $text, int $limit): array
    {
        if (!isset($this->children[$locationId])) {
            throw new NotFoundException('location', $locationId);
        }

        $found = [];
        foreach ($this->children as $nodes) {
            foreach ($nodes as $node) {
                if ($node->eligible && stripos($node->name, trim($text)) !== false) {
                    $found[$node->locationId] = $node;
                }
            }
        }

        return \array_slice(array_values($found), 0, $limit);
    }
}
