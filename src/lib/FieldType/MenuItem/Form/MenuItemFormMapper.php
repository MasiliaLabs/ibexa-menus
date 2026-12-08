<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\FieldType\MenuItem\Form;

use Ibexa\Contracts\ContentForms\Data\Content\FieldData;
use Ibexa\Contracts\ContentForms\FieldType\FieldValueFormMapperInterface;
use Symfony\Component\Form\FormInterface;

/**
 * The form of a content shows a field `menuitem` with the widget of the menus, as the field `ibexa_matrix` shows its table: one child,
 * `value`, created by the form factory and not initialized by itself. The field has no settings: it has no definition mapper.
 *
 * @internal
 */
final class MenuItemFormMapper implements FieldValueFormMapperInterface
{
    public function mapFieldValueForm(FormInterface $fieldForm, FieldData $data): void
    {
        $fieldDefinition = $data->getFieldDefinition();

        $fieldForm->add(
            $fieldForm->getConfig()->getFormFactory()->createBuilder()
                ->create('value', MenuPlacementType::class, [
                    'label' => $fieldDefinition->getName(),
                    'required' => $fieldDefinition->isRequired,
                ])
                ->setAutoInitialize(false)
                ->getForm(),
        );
    }
}
