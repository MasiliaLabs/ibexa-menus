<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Language;

use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\IbexaMenus\Language\MenuLanguages;
use Masilia\IbexaMenus\Tests\Support\FixedLanguages;
use Masilia\IbexaMenus\Tests\Support\Installation;
use PHPUnit\Framework\TestCase;

final class MenuLanguagesTest extends TestCase
{
    private function languages(?FixedLanguages $enabled = null): MenuLanguages
    {
        return new MenuLanguages($enabled ?? new FixedLanguages(['eng-GB', 'fre-FR', 'ara-MA', 'spa-ES']), Installation::scopes());
    }

    public function testAMenuOfASiteaccessIsWrittenInTheLanguagesOfThatSiteaccessOnly(): void
    {
        self::assertSame(['fre-FR'], $this->languages()->forScope('site_fr'));
        self::assertSame(['eng-GB', 'ara-MA'], $this->languages()->forScope('site_ar'), 'the language of the siteaccess and its fallback, in the order of the repository');
    }

    public function testAMenuOfASiteIsWrittenInTheLanguagesOfAllItsSiteaccesses(): void
    {
        self::assertSame(['eng-GB', 'fre-FR', 'ara-MA'], $this->languages()->forScope('site_group'));
        self::assertSame(['eng-GB'], $this->languages()->forScope('mattcch_group'));
    }

    public function testAMenuForEverySiteIsWrittenInAllTheLanguagesOfTheSites(): void
    {
        self::assertSame(['eng-GB', 'fre-FR', 'ara-MA'], $this->languages()->forScope(null), 'Spanish is enabled in the repository but no site shows it');
    }

    public function testAMenuOfBeforeTheScopesIsWrittenInTheLanguagesOfTheSitesThatHaveItsRoot(): void
    {
        self::assertSame(['eng-GB', 'fre-FR', 'ara-MA'], $this->languages()->forScope(null, 62));
        self::assertSame(['eng-GB'], $this->languages()->forScope(null, 795));
    }

    public function testWhatTheRepositoryHasNotEnabledIsNeverOffered(): void
    {
        self::assertSame(['eng-GB', 'fre-FR'], $this->languages(new FixedLanguages(['eng-GB', 'fre-FR']))->forScope('site_group'));
    }

    public function testAScopeWithNoEnabledLanguageIsWrittenInAllTheEnabledOnes(): void
    {
        self::assertSame(['spa-ES'], $this->languages(new FixedLanguages(['spa-ES']))->forScope('site_fr'));
        self::assertSame(['eng-GB', 'fre-FR', 'ara-MA', 'spa-ES'], $this->languages()->forScope('nothing_group'), 'an unknown scope has no language: the menu is not left with none');
    }

    public function testTheEditorOffersTheLanguagesOfTheScopeAndThoseInWhichTheMenuAlreadyHasATextIfTheyAreEnabled(): void
    {
        $items = [
            $this->item(LocalizedText::of(['fre-FR' => 'Accueil', 'spa-ES' => 'Inicio', 'xxx-XX' => 'Not a language'])),
            $this->item(LocalizedText::of(['eng-GB' => 'Home']), [$this->item(LocalizedText::of(['ara-MA' => 'x']))]),
        ];

        self::assertSame(['eng-GB', 'ara-MA', 'fre-FR', 'spa-ES'], $this->languages()->forEditor('site_ar', null, $items), 'the scope first, then the other enabled languages that a text is in: none of them is lost');
        self::assertSame(['fre-FR'], $this->languages()->forEditor('site_fr', null, []));
    }

    /** @param list<Item> $children */
    private function item(LocalizedText $name, array $children = []): Item
    {
        return new Item(1, 'r', ItemKind::Link, $name, LocalizedText::empty(), null, true, null, $children);
    }
}
