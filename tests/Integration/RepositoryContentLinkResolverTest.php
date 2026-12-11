<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Integration;

use Masilia\IbexaMenus\Resolver\RepositoryContentLinkResolver;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** What a menu shows of a page, read from the real repository: what the visitor may not see is left out. */
#[Group('integration')]
final class RepositoryContentLinkResolverTest extends RepositoryTestCase
{
    private function resolver(): RepositoryContentLinkResolver
    {
        $router = $this->createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturnCallback(static fn (string $name, array $parameters = []): string => '/page/'.($parameters['locationId'] ?? $name));

        return new RepositoryContentLinkResolver(self::getContentService(), self::getLocationService(), $router, new NullLogger());
    }

    public function testAPublishedVisiblePageIsFoundWithItsNamePerLanguage(): void
    {
        $page = $this->createFolder(['eng-GB' => 'About']);

        $found = $this->resolver()->find([$page->id], ['eng-GB'], null);

        self::assertArrayHasKey($page->id, $found);
        self::assertSame('About', $found[$page->id]->name);
        self::assertSame($page->contentInfo->mainLocationId, $found[$page->id]->locationId);
    }

    public function testAHiddenPageIsLeftOut(): void
    {
        $page = $this->createFolder(['eng-GB' => 'Secret']);
        self::getLocationService()->hideLocation(self::getLocationService()->loadLocation((int) $page->contentInfo->mainLocationId));

        self::assertSame([], $this->resolver()->find([$page->id], ['eng-GB'], null));
    }

    public function testAnUnpublishedDraftIsLeftOut(): void
    {
        $draft = $this->createFolder(['eng-GB' => 'Draft'], publish: false);

        self::assertSame([], $this->resolver()->find([$draft->id], ['eng-GB'], null));
    }

    public function testAPageInTheTrashIsLeftOut(): void
    {
        $page = $this->createFolder(['eng-GB' => 'Trashed']);
        self::getTrashService()->trash(self::getLocationService()->loadLocation((int) $page->contentInfo->mainLocationId));

        self::assertSame([], $this->resolver()->find([$page->id], ['eng-GB'], null));
    }

    public function testAPageTheUserMayNotReadIsLeftOutAndAnotherOneIsKept(): void
    {
        $page = $this->createFolder(['eng-GB' => 'About']);
        self::getPermissionResolver()->setCurrentUserReference($this->createUserWithoutRole('user_without_role'));

        self::assertSame([], $this->resolver()->find([$page->id], ['eng-GB'], null));
    }

    public function testAContentThatDoesNotExistIsLeftOutWithoutBreakingTheOthers(): void
    {
        $page = $this->createFolder(['eng-GB' => 'About']);

        $found = $this->resolver()->find([999999, $page->id], ['eng-GB'], null);

        self::assertSame([$page->id], array_keys($found));
    }
}
