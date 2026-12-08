<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\FieldType\Form;

use Ibexa\ContentForms\Data\Content\ContentCreateData;
use Ibexa\ContentForms\Data\Content\ContentUpdateData;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo as ApiContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\LocationCreateStruct;
use Ibexa\Core\Repository\Values\Content\Content;
use Ibexa\Core\Repository\Values\Content\Location;
use Ibexa\Core\Repository\Values\Content\VersionInfo;
use Masilia\IbexaMenus\FieldType\MenuItem\Form\EditContextReader;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;

final class EditContextReaderTest extends TestCase
{
    private function location(int $id, string $path, int $contentId, int $parentId = 0): Location
    {
        return new Location(['id' => $id, 'pathString' => $path, 'parentLocationId' => $parentId, 'contentInfo' => new ApiContentInfo(['id' => $contentId])]);
    }

    private function service(): LocationService
    {
        $service = $this->createStub(LocationService::class);
        $locations = [
            62 => $this->location(62, '/1/2/62/', 200),
            184 => $this->location(184, '/1/2/62/184/', 184, 62),
            300 => $this->location(300, '/1/2/300/', 300),
        ];
        $service->method('loadLocation')->willReturnCallback(static fn (int $id) => $locations[$id] ?? throw new RuntimeException('no access'));

        return $service;
    }

    private function draft(int $status, string $main = 'eng-GB'): Content
    {
        $info = new ApiContentInfo(['id' => 12, 'name' => 'Team', 'mainLanguageCode' => $main, 'status' => $status]);

        return new Content(['versionInfo' => new VersionInfo(['contentInfo' => $info, 'versionNo' => 1, 'initialLanguageCode' => $main])]);
    }

    public function testANewContentIsUnderTheLocationsItIsCreatedFor(): void
    {
        $data = new ContentCreateData(['mainLanguageCode' => 'fre-FR']);
        $data->addLocationStruct(new LocationCreateStruct(['parentLocationId' => 184]));
        $data->addLocationStruct(new LocationCreateStruct(['parentLocationId' => 300]));
        $data->addLocationStruct(new LocationCreateStruct(['parentLocationId' => 999]));

        $context = (new EditContextReader($this->service()))->read($data);

        self::assertNotNull($context);
        self::assertNull($context->contentId);
        self::assertSame('fre-FR', $context->language);
        self::assertTrue($context->mainLanguage);
        self::assertSame([[184, [1, 2, 62, 184], 184], [300, [1, 2, 300], 300]], array_map(static fn ($p): array => [$p->id, $p->path, $p->contentId], $context->parents), 'a location that cannot be read is left out');
    }

    public function testADraftNeverPublishedIsUnderTheLocationsItWasCreatedFor(): void
    {
        $service = $this->createStub(LocationService::class);
        $service->method('loadParentLocationsForDraftContent')->willReturn([$this->location(62, '/1/2/62/', 200)]);
        $service->method('loadLocation')->willReturn($this->location(62, '/1/2/62/', 200));
        $data = new ContentUpdateData(['contentDraft' => $this->draft(ApiContentInfo::STATUS_DRAFT), 'initialLanguageCode' => 'eng-GB']);

        $context = (new EditContextReader($service))->read($data);

        self::assertNotNull($context);
        self::assertSame(12, $context->contentId);
        self::assertSame([[62, [1, 2, 62], 200]], array_map(static fn ($p): array => [$p->id, $p->path, $p->contentId], $context->parents));
    }

    public function testAPublishedContentIsUnderTheParentsOfItsLocations(): void
    {
        $service = $this->createStub(LocationService::class);
        $service->method('loadLocations')->willReturn([$this->location(500, '/1/2/62/184/500/', 12, 184)]);
        $service->method('loadLocation')->willReturnCallback(fn (int $id) => $this->service()->loadLocation($id));
        $data = new ContentUpdateData(['contentDraft' => $this->draft(ApiContentInfo::STATUS_PUBLISHED), 'initialLanguageCode' => 'eng-GB']);

        $context = (new EditContextReader($service))->read($data);

        self::assertNotNull($context);
        self::assertSame([[184, [1, 2, 62, 184], 184]], array_map(static fn ($p): array => [$p->id, $p->path, $p->contentId], $context->parents));
        self::assertTrue($context->mainLanguage);
        self::assertSame('Team', $context->label, 'the name of the page, for its node in the menu tree');
    }

    public function testATranslationIsNotInTheMainLanguage(): void
    {
        $service = $this->createStub(LocationService::class);
        $service->method('loadLocations')->willReturn([]);
        $data = new ContentUpdateData(['contentDraft' => $this->draft(ApiContentInfo::STATUS_PUBLISHED, 'eng-GB'), 'initialLanguageCode' => 'fre-FR']);

        $context = (new EditContextReader($service))->read($data);

        self::assertNotNull($context);
        self::assertSame('fre-FR', $context->language);
        self::assertFalse($context->mainLanguage);
    }

    public function testAPlaceThatCannotBeReadLeavesTheOthersAlone(): void
    {
        $service = $this->createStub(LocationService::class);
        $service->method('loadLocations')->willThrowException(new RuntimeException('no access'));
        $data = new ContentUpdateData(['contentDraft' => $this->draft(ApiContentInfo::STATUS_PUBLISHED), 'initialLanguageCode' => 'eng-GB']);

        $context = (new EditContextReader($service))->read($data);

        self::assertNotNull($context);
        self::assertSame([], $context->parents);
    }

    public function testAnythingElseIsNotAContent(): void
    {
        self::assertNull((new EditContextReader($this->service()))->read(new stdClass()));
        self::assertNull((new EditContextReader($this->service()))->read(null));
    }
}
