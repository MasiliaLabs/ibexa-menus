<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Persistence;

use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\IbexaMenus\Persistence\Entity\ContainerMenuItem;
use Masilia\IbexaMenus\Persistence\Entity\ContentMenuItem;
use Masilia\IbexaMenus\Persistence\Entity\LinkMenuItem;
use Masilia\IbexaMenus\Persistence\Entity\Menu;
use Masilia\IbexaMenus\Persistence\Entity\MenuItem;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/** What the mapping says, without a database: it has to stay what the tables hold. */
final class EntityMappingTest extends TestCase
{
    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return ClassMetadata<T>
     */
    private function metadata(string $class): ClassMetadata
    {
        $metadata = new ClassMetadata($class);
        (new AttributeDriver([__DIR__.'/../../../src/lib/Persistence/Entity']))->loadMetadataForClass($class, $metadata);

        return $metadata;
    }

    public function testDiscriminatorMapKeepsTheStoredValues(): void
    {
        $metadata = $this->metadata(MenuItem::class);

        self::assertSame(
            ['menuitem' => LinkMenuItem::class, 'contentmenuitem' => ContentMenuItem::class, 'containermenuitem' => ContainerMenuItem::class],
            $metadata->discriminatorMap,
            'These three strings are in the rows of the table: they must never change.',
        );
        self::assertSame('type', $metadata->discriminatorColumn['name'] ?? null);
        self::assertSame(ClassMetadata::INHERITANCE_TYPE_SINGLE_TABLE, $metadata->inheritanceType);
    }

    public function testItemKindValuesEqualTheDiscriminatorMap(): void
    {
        $map = $this->metadata(MenuItem::class)->discriminatorMap;

        self::assertEqualsCanonicalizing(array_map(static fn (ItemKind $kind): string => $kind->value, ItemKind::cases()), array_keys($map));
        foreach ($map as $value => $class) {
            $item = (new ReflectionClass($class))->newInstanceWithoutConstructor();
            self::assertInstanceOf(MenuItem::class, $item);
            self::assertSame($value, $item->kind()->value, $class.' says another kind than the map does.');
        }
    }

    public function testTableIndexesMatchTheMigration(): void
    {
        $item = $this->metadata(MenuItem::class);
        $menu = $this->metadata(Menu::class);

        self::assertSame('menu_manager_menu_item', $item->getTableName());
        self::assertSame('menu_manager_menu', $menu->getTableName());
        self::assertSame(['content_id'], $item->table['indexes']['menu_manager_menu_item_content_id_idx']['columns']);
        self::assertSame(['menu_id', 'parent_id', 'position'], $item->table['indexes']['menu_manager_menu_item_tree_idx']['columns']);
        self::assertSame(['remote_id'], $item->table['uniqueConstraints']['menu_manager_menu_item_remote_id_uq']['columns']);
        self::assertSame(['remote_id'], $menu->table['uniqueConstraints']['menu_manager_menu_remote_id_uq']['columns']);
        self::assertSame(['type', 'root_location_id'], $menu->table['uniqueConstraints']['menu_manager_menu_type_root_uq']['columns']);
    }

    public function testMenuIdIsNotNullable(): void
    {
        $association = $this->metadata(MenuItem::class)->associationMappings['menu'];

        self::assertSame('menu_id', $association['joinColumns'][0]['name']);
        self::assertFalse($association['joinColumns'][0]['nullable']);
        self::assertTrue($this->metadata(MenuItem::class)->associationMappings['parent']['joinColumns'][0]['nullable']);
    }

    public function testNothingCascadesAndNothingIsRemovedByOrphanRemoval(): void
    {
        $metadata = $this->metadata(MenuItem::class);

        foreach (['menu', 'parent'] as $association) {
            self::assertSame([], $metadata->associationMappings[$association]['cascade'] ?? []);
            self::assertFalse($metadata->associationMappings[$association]['orphanRemoval'] ?? false);
        }
    }

    public function testTheColumnsAreThoseOfTheTables(): void
    {
        $item = $this->metadata(MenuItem::class);

        self::assertSame('text', $item->fieldMappings['url']['type']);
        self::assertSame('text', $item->fieldMappings['options']['type']);
        self::assertSame('integer', $item->fieldMappings['contentId']['type']);
        self::assertSame('content_id', $item->fieldMappings['contentId']['columnName']);
        self::assertTrue($this->metadata(Menu::class)->fieldMappings['rootLocationId']['nullable']);
    }
}
