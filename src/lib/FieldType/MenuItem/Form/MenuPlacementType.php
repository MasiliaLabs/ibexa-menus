<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\FieldType\MenuItem\Form;

use JsonException;
use Masilia\IbexaMenus\FieldType\MenuItem\Value;
use Masilia\IbexaMenus\FieldType\MenuItem\ValueConverter;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\DataTransformerInterface;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The value of a field `menuitem` in the form of a content: the placements as the JSON that the widget (a React app) reads and writes,
 * and, for the widget, what it offers (`placement_options`: the menus, their items, where the content is now). The value comes back to the
 * field type as the hash it knows, and the field type validates it as it does any other.
 *
 * The name of the block is the one Ibexa gives to the form types of its field types (`ezplatform_fieldtype_<identifier>`).
 *
 * @internal
 */
final class MenuPlacementType extends AbstractType
{
    public const string BLOCK_PREFIX = 'ezplatform_fieldtype_menuitem';

    public function __construct(
        private readonly ValueConverter $converter,
        private readonly EditContextReader $contexts,
        private readonly PlacementOptions $options,
    ) {
    }

    public function getBlockPrefix(): string
    {
        return self::BLOCK_PREFIX;
    }

    public function getParent(): string
    {
        return HiddenType::class;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        // The data is a Value, the view data a string: Symfony must not deduce a class from the Value it is given.
        $resolver->setDefault('data_class', null);
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addModelTransformer(new readonly class($this->converter) implements DataTransformerInterface {
            public function __construct(private ValueConverter $converter)
            {
            }

            /** @return string The placements as JSON; nothing when there are none */
            public function transform(mixed $value): string
            {
                if (!$value instanceof Value || $value->placements === []) {
                    return '';
                }

                return json_encode($this->converter->toHash($value), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
            }

            public function reverseTransform(mixed $value): Value
            {
                if (!\is_string($value) || trim($value) === '') {
                    return new Value();
                }

                try {
                    $hash = json_decode($value, true, 512, \JSON_THROW_ON_ERROR);
                } catch (JsonException $e) {
                    throw new TransformationFailedException('The placements are not JSON.', 0, $e);
                }
                if (!\is_array($hash)) {
                    throw new TransformationFailedException('The placements are not a list.');
                }

                return $this->converter->fromHash($hash);
            }
        });
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $context = $this->contexts->read($form->getRoot()->getData());
        $view->vars['placement_options'] = $context === null ? null : $this->options->build($context);
    }
}
