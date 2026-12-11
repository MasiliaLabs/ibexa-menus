<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Integration;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Masilia\IbexaMenus\Api\RepositoryContentTree;
use PHPUnit\Framework\Attributes\Group;

/** The content tree of the editor, read from the real repository: it walks the containers the user may read, in the order of Ibexa. */
#[Group('integration')]
final class RepositoryContentTreeTest extends RepositoryTestCase
{
    /** @param array<string, mixed> $parameters */
    private function tree(array $parameters = []): RepositoryContentTree
    {
        $config = $this->createStub(ConfigResolverInterface::class);
        $config->method('getParameter')->willReturnCallback(static fn (string $name): mixed => $parameters[$name] ?? ($name === 'languages' ? ['eng-GB'] : null));

        return new RepositoryContentTree(self::getContentService(), self::getLocationService(), self::getContentTypeService(), $config, self::getSearchService());
    }

    public function testTheStartLocationIsTheOneOfTheSiteWhenNoRootIsGiven(): void
    {
        $tree = $this->tree(['content.tree_root.location_id' => '2']);

        self::assertSame(2, $tree->startLocation(null));
        self::assertSame(77, $tree->startLocation(77));
    }

    public function testTheChildrenOfALocationAreListedWithTheirNamesAndTheContainersAreKept(): void
    {
        $parent = $this->createFolder(['eng-GB' => 'Parent']);
        $this->createFolder(['eng-GB' => 'Child one'], (int) $parent->contentInfo->mainLocationId);
        $this->createFolder(['eng-GB' => 'Child two'], (int) $parent->contentInfo->mainLocationId);

        $page = $this->tree()->page((int) $parent->contentInfo->mainLocationId, 0, 10);

        self::assertSame('Parent', $page->location->name);
        self::assertSame(['Child one', 'Child two'], array_map(static fn ($node) => $node->name, $page->children));
        self::assertTrue($page->children[0]->isContainer, 'a folder is a container: it is kept to walk down it');
        self::assertFalse($page->children[0]->eligible, 'a folder has no menuitem field, so it cannot go in a menu itself');
        self::assertSame(2, $page->total);
    }

    public function testAPageIsReadInParts(): void
    {
        $parent = $this->createFolder(['eng-GB' => 'Parent']);
        foreach (['A', 'B', 'C'] as $name) {
            $this->createFolder(['eng-GB' => $name], (int) $parent->contentInfo->mainLocationId);
        }

        $first = $this->tree()->page((int) $parent->contentInfo->mainLocationId, 0, 2);
        $second = $this->tree()->page((int) $parent->contentInfo->mainLocationId, 2, 2);

        self::assertSame(['A', 'B'], array_map(static fn ($node) => $node->name, $first->children));
        self::assertTrue($first->hasMore());
        self::assertSame(['C'], array_map(static fn ($node) => $node->name, $second->children));
        self::assertFalse($second->hasMore());
    }

    public function testAContentTypeTheSiteHidesIsLeftOut(): void
    {
        $parent = $this->createFolder(['eng-GB' => 'Parent']);
        $this->createFolder(['eng-GB' => 'Child'], (int) $parent->contentInfo->mainLocationId);

        $page = $this->tree(['content_tree' => ['hidden_content_types' => ['folder']]])->page((int) $parent->contentInfo->mainLocationId, 0, 10);

        self::assertSame([], $page->children);
    }

    public function testWhatTheUserMayNotReadIsNotListed(): void
    {
        $parent = $this->createFolder(['eng-GB' => 'Parent']);
        $this->createFolder(['eng-GB' => 'Child'], (int) $parent->contentInfo->mainLocationId);
        self::getPermissionResolver()->setCurrentUserReference($this->createUserWithoutRole('user_without_role'));

        $this->expectException(\Ibexa\Contracts\Core\Repository\Exceptions\UnauthorizedException::class);
        $this->tree()->page((int) $parent->contentInfo->mainLocationId, 0, 10);
    }
}
