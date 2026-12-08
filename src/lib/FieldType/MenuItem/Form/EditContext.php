<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\FieldType\MenuItem\Form;

/**
 * What the field of a menu needs to know of the content that is being edited.
 *
 * @internal
 */
final readonly class EditContext
{
    /**
     * @param int|null             $contentId    null for a content that does not exist yet
     * @param list<ParentLocation> $parents      the locations it is (or will be) under
     * @param string               $language     the language of the form
     * @param bool                 $mainLanguage whether the form is in the main language of the content: the only one that says where it is
     */
    public function __construct(
        public ?int $contentId,
        public array $parents,
        public string $language,
        public bool $mainLanguage,
        public string $label = '',
    ) {
    }
}
