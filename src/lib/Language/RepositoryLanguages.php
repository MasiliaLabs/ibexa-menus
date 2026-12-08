<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Language;

use Ibexa\Contracts\Core\Repository\LanguageService;

/**
 * The enabled languages of the repository.
 *
 * @internal
 */
final readonly class RepositoryLanguages implements Languages
{
    public function __construct(private LanguageService $languages)
    {
    }

    public function codes(): array
    {
        $codes = [];
        foreach ($this->languages->loadLanguages() as $language) {
            if ($language->enabled) {
                $codes[] = $language->languageCode;
            }
        }

        return $codes;
    }
}
