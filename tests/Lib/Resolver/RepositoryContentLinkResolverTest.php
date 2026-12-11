<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Resolver;

use Ibexa\Contracts\Core\Repository\ContentService;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\VersionInfo;
use Ibexa\Core\Repository\Values\Content\Location;
use Masilia\IbexaMenus\Resolver\RepositoryContentLinkResolver;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class RepositoryContentLinkResolverTest extends TestCase
{
    /** @var list<string> */
    private array $logged = [];

    private int $singleReads = 0;

    private int $batchReads = 0;

    private bool $batchFails = false;

    private function info(int $id, int $status = ContentInfo::STATUS_PUBLISHED, bool $hidden = false, ?int $mainLocationId = null): ContentInfo
    {
        return new ContentInfo(['id' => $id, 'name' => 'Main '.$id, 'status' => $status, 'isHidden' => $hidden, 'mainLocationId' => $mainLocationId ?? 100 + $id]);
    }

    /**
     * @param array<int, ContentInfo> $infos
     * @param list<int>               $invisibleLocations
     */
    private function resolver(array $infos, array $invisibleLocations = [], ?callable $names = null): RepositoryContentLinkResolver
    {
        $contents = $this->createStub(ContentService::class);
        $contents->method('loadContentInfoList')->willReturn($infos);
        $version = function (ContentInfo $info) use ($names): VersionInfo {
            $version = $this->createStub(VersionInfo::class);
            $version->method('getName')->willReturnCallback(static fn (?string $language = null): ?string => $names !== null ? $names($info->id, $language) : null);

            return $version;
        };
        $contents->method('loadVersionInfo')->willReturnCallback(function (ContentInfo $info) use ($version): VersionInfo {
            ++$this->singleReads;

            return $version($info);
        });
        $contents->method('loadVersionInfoListByContentInfo')->willReturnCallback(function (array $infos) use ($version): array {
            ++$this->batchReads;
            if ($this->batchFails) {
                throw new RuntimeException('the batch is down');
            }
            $found = [];
            foreach ($infos as $info) {
                $found[$info->id] = $version($info);
            }

            return $found;
        });

        $locations = $this->createStub(LocationService::class);
        $locations->method('loadLocationList')->willReturnCallback(function (array $ids) use ($infos, $invisibleLocations): array {
            $found = [];
            foreach ($infos as $info) {
                if (\in_array($info->mainLocationId, $ids, true)) {
                    $found[$info->mainLocationId] = new Location([
                        'id' => $info->mainLocationId,
                        'remoteId' => 'remote-'.$info->id,
                        'invisible' => \in_array($info->mainLocationId, $invisibleLocations, true),
                        'pathString' => '/1/2/'.$info->mainLocationId.'/',
                        'contentInfo' => $info,
                    ]);
                }
            }

            return $found;
        });

        $router = $this->createStub(UrlGeneratorInterface::class);
        $router->method('generate')->willReturnCallback(static fn (string $route, array $parameters): string => 'https://site.test/l'.$parameters['location']->getId().'?sa='.($parameters['siteaccess'] ?? '-'));

        $logger = new class($this->logged) extends AbstractLogger {
            /** @param list<string> $logged */
            public function __construct(private array &$logged)
            {
            }

            public function log($level, Stringable|string $message, array $context = []): void
            {
                $replacements = [];
                foreach ($context as $key => $value) {
                    if (\is_scalar($value)) {
                        $replacements['{'.$key.'}'] = (string) $value;
                    }
                }
                $this->logged[] = $level.': '.strtr((string) $message, $replacements);
            }
        };

        return new RepositoryContentLinkResolver($contents, $locations, $router, $logger);
    }

    public function testAVisibleContentLeadsToItsMainLocation(): void
    {
        $links = $this->resolver([5 => $this->info(5)], names: static fn (int $id, ?string $language): ?string => $language === 'fre-FR' ? 'Cinq' : null)->find([5], ['fre-FR'], 'site_fr');

        self::assertSame('Cinq', $links[5]->name);
        self::assertSame(105, $links[5]->locationId);
        self::assertSame('remote-5', $links[5]->locationRemoteId);
        self::assertSame('https://site.test/l105?sa=site_fr', $links[5]->uri);
        self::assertSame('/1/2/105/', $links[5]->locationPath);
    }

    public function testTheNameFallsBackToTheNextLanguageThenToTheNameOfTheContent(): void
    {
        $resolver = $this->resolver([5 => $this->info(5)], names: static fn (int $id, ?string $language): ?string => $language === 'eng-GB' ? 'Five' : null);

        self::assertSame('Five', $resolver->find([5], ['fre-FR', 'eng-GB'], null)[5]->name);
        self::assertSame('Main 5', $resolver->find([5], ['ger-DE'], null)[5]->name);
        self::assertStringEndsWith('sa=-', $resolver->find([5], [], null)[5]->uri, 'No siteaccess parameter without a siteaccess.');
    }

    public function testWhatTheVisitorCannotSeeIsNotInTheResult(): void
    {
        $resolver = $this->resolver([
            1 => $this->info(1),
            2 => $this->info(2, ContentInfo::STATUS_DRAFT),
            3 => $this->info(3, ContentInfo::STATUS_TRASHED),
            4 => $this->info(4, hidden: true),
            6 => $this->info(6),
        ], invisibleLocations: [106]);

        $links = $resolver->find([1, 2, 3, 4, 5, 6], ['fre-FR'], null);

        self::assertSame([1], array_keys($links), '2 is a draft, 3 is in the trash, 4 is hidden, 5 is gone or not readable, 6 is on a hidden location.');
        self::assertContains('debug: A menu item leaves out content 5: it does not exist or the user may not read it.', $this->logged);
    }

    public function testAContentWithoutAMainLocationIsLeftOut(): void
    {
        $info = new ContentInfo(['id' => 8, 'name' => 'x', 'status' => ContentInfo::STATUS_PUBLISHED, 'isHidden' => false, 'mainLocationId' => null]);

        self::assertSame([], $this->resolver([8 => $info])->find([8], [], null));
    }

    public function testNothingIsAskedForNoContent(): void
    {
        self::assertSame([], $this->resolver([])->find([], ['fre-FR'], null));
    }

    public function testTheNamesOfAllThePagesAreReadInOneCall(): void
    {
        $infos = [1 => $this->info(1), 2 => $this->info(2), 3 => $this->info(3)];

        $links = $this->resolver($infos, [], static fn (int $id, ?string $language): ?string => sprintf('Name %d %s', $id, $language))->find([1, 2, 3], ['eng-GB'], null);

        self::assertSame(['Name 1 eng-GB', 'Name 2 eng-GB', 'Name 3 eng-GB'], array_map(static fn ($link): string => $link->name, array_values($links)));
        self::assertSame([1, 0], [$this->batchReads, $this->singleReads]);
    }

    public function testNothingIsReadForPagesThatAreLeftOut(): void
    {
        $this->resolver([1 => $this->info(1, hidden: true)])->find([1], ['eng-GB'], null);

        self::assertSame([0, 0], [$this->batchReads, $this->singleReads]);
    }

    public function testWhenTheBatchFailsEachPageReadsItsOwnNameAndTheFailureIsLogged(): void
    {
        $this->batchFails = true;

        $links = $this->resolver([1 => $this->info(1), 2 => $this->info(2)], [], static fn (int $id): string => 'Own '.$id)->find([1, 2], ['eng-GB'], null);

        self::assertSame(['Own 1', 'Own 2'], array_map(static fn ($link): string => $link->name, array_values($links)));
        self::assertSame(2, $this->singleReads);
        self::assertNotSame([], array_filter($this->logged, static fn (string $line): bool => str_contains($line, 'one by one')));
    }
}
