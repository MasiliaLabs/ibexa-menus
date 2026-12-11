<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Bundle\Resources;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The texts of the package: both languages have the same keys, every text the admin script falls back on is translated, and none is empty. */
final class TranslationsTest extends TestCase
{
    private const string TRANSLATIONS = __DIR__.'/../../../src/bundle/Resources/translations/';
    private const string MESSAGES = __DIR__.'/../../../src/bundle/Resources/public/admin/menus/messages.ts';

    /** What the server asks for (the sidebar, the title of the page, the labels of the types of the host): not in the script. */
    private const array SERVER_SIDE = ['menu.menus', 'menu.type.main', 'menu.type.footer', 'menu.type.footer_bottom'];

    /** @return array<string, array{string}> */
    public static function domains(): array
    {
        return ['the admin texts' => ['masilia_ibexa_menus'], 'the policy labels' => ['forms'], 'the field type name' => ['ibexa_fieldtypes']];
    }

    /** @return array<string, string> key => text */
    private function units(string $domain, string $language): array
    {
        $xml = simplexml_load_string((string) file_get_contents(self::TRANSLATIONS.$domain.'.'.$language.'.xlf'));
        self::assertNotFalse($xml);
        $units = [];
        foreach ($xml->file->body->{'trans-unit'} as $unit) {
            $units[(string) $unit['id']] = (string) $unit->target;
        }

        return $units;
    }

    /** @return list<string> the keys of the English texts of the admin script */
    private function scriptKeys(): array
    {
        preg_match_all("/^\\s+'([^']+)':/m", (string) file_get_contents(self::MESSAGES), $found);

        return $found[1];
    }

    #[DataProvider('domains')]
    public function testBothLanguagesHaveTheSameKeys(string $domain): void
    {
        $en = array_keys($this->units($domain, 'en'));
        $fr = array_keys($this->units($domain, 'fr'));

        self::assertNotEmpty($en);
        self::assertSame([], array_values(array_diff($en, $fr)), 'missing in French');
        self::assertSame([], array_values(array_diff($fr, $en)), 'missing in English');
    }

    #[DataProvider('domains')]
    public function testNoTextIsEmpty(string $domain): void
    {
        foreach (['en', 'fr'] as $language) {
            foreach ($this->units($domain, $language) as $key => $text) {
                self::assertNotSame('', trim($text), sprintf('%s (%s): %s is empty', $domain, $language, $key));
                self::assertNotSame($key, $text, sprintf('%s (%s): %s is not translated', $domain, $language, $key));
            }
        }
    }

    public function testEveryTextTheAdminScriptFallsBackOnIsTranslated(): void
    {
        foreach (['en', 'fr'] as $language) {
            $units = $this->units('masilia_ibexa_menus', $language);

            self::assertSame([], array_values(array_diff($this->scriptKeys(), array_keys($units))), 'missing in '.$language);
        }
    }

    public function testTheEnglishTextsAreTheOnesTheScriptFallsBackOn(): void
    {
        $script = (string) file_get_contents(self::MESSAGES);
        $en = $this->units('masilia_ibexa_menus', 'en');

        foreach ($this->scriptKeys() as $key) {
            // The text of a key in the script is the one of the English file (a fallback that differs would show another text before the translations load).
            if (preg_match("/'".preg_quote($key, '/')."': '((?:[^'\\\\]|\\\\.)*)'/", $script, $match) === 1) {
                self::assertSame(stripcslashes($match[1]), $en[$key], $key);
            }
        }
    }

    public function testNoTextIsLeftThatNothingAsksFor(): void
    {
        $unused = array_diff(array_keys($this->units('masilia_ibexa_menus', 'en')), $this->scriptKeys(), self::SERVER_SIDE);

        self::assertSame([], array_values($unused), 'a text that neither the script nor the server asks for');
    }

    public function testTheDefaultTypesOfTheHostHaveALabelInBothLanguages(): void
    {
        foreach (['en', 'fr'] as $language) {
            $units = $this->units('masilia_ibexa_menus', $language);
            foreach (['menu.type.main', 'menu.type.footer', 'menu.type.footer_bottom'] as $key) {
                self::assertArrayHasKey($key, $units, $language);
            }
        }
        self::assertSame('Menu principal', $this->units('masilia_ibexa_menus', 'fr')['menu.type.main']);
    }

    public function testThePolicyLabelsNameTheModuleAndItsThreeFunctions(): void
    {
        $keys = array_keys($this->units('forms', 'en'));

        foreach (['role.policy.masilia_menu', 'role.policy.masilia_menu.view', 'role.policy.masilia_menu.manage', 'role.policy.masilia_menu.place'] as $key) {
            self::assertContains($key, $keys);
        }
    }
}
