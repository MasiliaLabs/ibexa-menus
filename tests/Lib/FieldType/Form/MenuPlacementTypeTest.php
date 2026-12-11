<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\FieldType\Form;

use Ibexa\ContentForms\Data\Content\ContentCreateData;
use Ibexa\Contracts\Core\Repository\LocationService;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Masilia\Contracts\IbexaMenus\Value\Placement;
use Masilia\IbexaMenus\FieldType\MenuItem\Form\EditContextReader;
use Masilia\IbexaMenus\FieldType\MenuItem\Form\MenuPlacementType;
use Masilia\IbexaMenus\FieldType\MenuItem\Form\PlacementOptions;
use Masilia\IbexaMenus\FieldType\MenuItem\Value;
use Masilia\IbexaMenus\FieldType\MenuItem\ValueConverter;
use Masilia\IbexaMenus\Placement\ItemLabels;
use Masilia\IbexaMenus\Tests\Support\FakeContentSummaries;
use Masilia\IbexaMenus\Tests\Support\FixedAffectedMenus;
use Masilia\IbexaMenus\Tests\Support\MenusFixture;
use Masilia\IbexaMenus\Tests\Support\Permissions;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\Forms;

final class MenuPlacementTypeTest extends TestCase
{
    private MenusFixture $fixture;

    protected function setUp(): void
    {
        $this->fixture = new MenusFixture();
    }

    private function factory(): FormFactoryInterface
    {
        $type = new MenuPlacementType(
            new ValueConverter(),
            new EditContextReader($this->createStub(LocationService::class)),
            new PlacementOptions($this->fixture->service, new FixedAffectedMenus(), new ItemLabels(new FakeContentSummaries()), Permissions::all($this->createStub(PermissionResolver::class))),
        );

        return Forms::createFormFactoryBuilder()->addType($type)->getFormFactory();
    }

    public function testThePlacementsAreTheJsonOfTheHashThatTheFieldTypeStores(): void
    {
        $form = $this->factory()->create(MenuPlacementType::class, new Value(new Placement(25, 4, null, 2, true), new Placement(null, 5, 22, 0)));

        self::assertSame(
            [['id' => 25, 'menuId' => 4, 'parentId' => null, 'position' => 2, 'moved' => true], ['id' => null, 'menuId' => 5, 'parentId' => 22, 'position' => 0, 'moved' => false]],
            json_decode((string) $form->getViewData(), true),
        );
    }

    public function testNoPlacementIsAnEmptyInput(): void
    {
        self::assertSame('', $this->factory()->create(MenuPlacementType::class, new Value())->getViewData());
        self::assertSame('', $this->factory()->create(MenuPlacementType::class, null)->getViewData());
    }

    public function testWhatTheWidgetWritesBecomesAValue(): void
    {
        $form = $this->factory()->create(MenuPlacementType::class, new Value());

        $form->submit('[{"id":null,"menuId":4,"parentId":22,"position":1,"moved":false},{"id":9,"menuId":5,"parentId":null,"position":0,"moved":true}]');

        self::assertTrue($form->isSynchronized());
        $value = $form->getData();
        self::assertInstanceOf(Value::class, $value);
        self::assertEquals([new Placement(null, 4, 22, 1), new Placement(9, 5, null, 0, true)], $value->placements);
    }

    public function testAnEmptyInputIsNoPlacement(): void
    {
        $form = $this->factory()->create(MenuPlacementType::class, new Value(new Placement(1, 1, null, 0)));

        $form->submit('');

        self::assertEquals(new Value(), $form->getData());
    }

    public function testWhatIsNotJsonOrNotAListIsRefused(): void
    {
        foreach (['{not json', '"text"', '12'] as $input) {
            $form = $this->factory()->create(MenuPlacementType::class, new Value());
            $form->submit($input);

            self::assertFalse($form->isSynchronized(), $input);
        }
    }

    public function testTheWidgetIsOnlyToldWhatItNeedsWhenTheFormIsThatOfAContent(): void
    {
        $alone = $this->factory()->createBuilder(FormType::class, new stdClass())->add('value', MenuPlacementType::class, ['mapped' => false])->getForm()->createView();
        self::assertNull($alone['value']->vars['placement_options']);

        $this->fixture->menu('Main', 'main', null);
        $content = $this->factory()->createBuilder(FormType::class, new ContentCreateData(['mainLanguageCode' => 'eng-GB']))->add('value', MenuPlacementType::class, ['mapped' => false])->getForm()->createView();
        $options = $content['value']->vars['placement_options'];
        self::assertSame(['Main'], array_column($options['menus'], 'name'));
        self::assertTrue($options['editable']);
    }

    public function testTheBlockIsTheOneIbexaGivesToTheFormTypesOfItsFieldTypes(): void
    {
        self::assertSame('ezplatform_fieldtype_menuitem', $this->factory()->create(MenuPlacementType::class)->getConfig()->getType()->getBlockPrefix());
    }
}
