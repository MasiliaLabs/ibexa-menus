<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Contracts;

use LogicException;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use PHPUnit\Framework\TestCase;

final class LocalizedTextTest extends TestCase
{
    public function testReadsJsonAndLegacyPlainString(): void
    {
        $json = LocalizedText::fromStorage('{"eng-GB":"Quick Links","fre-FR":"Liens rapides"}');
        self::assertSame('Liens rapides', $json->get('fre-FR'));
        self::assertSame('Quick Links', $json->get('eng-GB'));
        self::assertNull($json->get('ara-MA'));

        // The oldest rows hold the text itself: it is meant for every language.
        $plain = LocalizedText::fromStorage('Home');
        self::assertSame('Home', $plain->get('eng-GB'));
        self::assertSame('Home', $plain->get('fre-FR'));
    }

    public function testAPlainStringThatIsValidJsonIsStillJustAName(): void
    {
        self::assertSame('2024', LocalizedText::fromStorage('2024')->get('eng-GB'));
        self::assertSame('["a"]', LocalizedText::fromStorage('["a"]')->get('eng-GB'));
        self::assertSame('true', LocalizedText::fromStorage('true')->get('eng-GB'));
    }

    public function testWritesJsonWithLanguageCodesOnly(): void
    {
        $text = LocalizedText::fromStorage('Home')->expandedTo(['eng-GB', 'fre-FR']);

        self::assertSame('{"eng-GB":"Home","fre-FR":"Home"}', $text->toStorage());
        self::assertStringNotContainsString(LocalizedText::ANY, (string) $text->toStorage());
        self::assertSame('{"fre-FR":"Café"}', LocalizedText::of(['fre-FR' => 'Café'])->toStorage(), 'No escaping of what is readable.');
    }

    public function testATextForEveryLanguageCannotBeStoredBeforeItIsExpanded(): void
    {
        $this->expectException(LogicException::class);

        LocalizedText::fromStorage('Home')->toStorage();
    }

    public function testExpandingKeepsTheTextsOfTheLanguagesThatHaveOne(): void
    {
        $text = LocalizedText::fromStorage('{"fre-FR":"Accueil"}')->expandedTo(['eng-GB', 'fre-FR']);

        self::assertSame('{"fre-FR":"Accueil"}', $text->toStorage(), 'Nothing meant for every language: nothing to expand.');

        $plain = LocalizedText::fromStorage('Home')->with('fre-FR', 'Accueil')->expandedTo(['eng-GB', 'fre-FR']);
        self::assertSame('Accueil', $plain->get('fre-FR'));
        self::assertSame('Home', $plain->get('eng-GB'));
    }

    public function testFallsBackThroughPrioritizedLanguages(): void
    {
        $text = LocalizedText::of(['fre-FR' => 'Accueil', 'eng-GB' => 'Home']);

        self::assertSame('Accueil', $text->resolve(['fre-FR', 'eng-GB']));
        self::assertSame('Home', $text->resolve(['ara-MA', 'eng-GB']));
        self::assertNull($text->resolve(['ara-MA']));
        self::assertSame('Home', LocalizedText::fromStorage('Home')->resolve(['ara-MA']), 'A text for every language answers any list.');
    }

    public function testEmptyClearsTheValue(): void
    {
        $text = LocalizedText::of(['eng-GB' => 'Home', 'fre-FR' => 'Accueil']);

        self::assertSame('{"eng-GB":"Home"}', $text->with('fre-FR', '')->toStorage());
        self::assertSame('{"eng-GB":"Home"}', $text->with('fre-FR', null)->toStorage());
        self::assertTrue($text->with('fre-FR', '  ')->with('eng-GB', null)->isEmpty());
        self::assertNull(LocalizedText::of(['eng-GB' => '  '])->toStorage());
        self::assertNull(LocalizedText::fromStorage('')->toStorage());
        self::assertNull(LocalizedText::fromStorage('{}')->toStorage());
        self::assertNull(LocalizedText::fromStorage(null)->toStorage());
    }

    public function testTwoTextsAreEqualWhateverTheOrderOfTheirLanguages(): void
    {
        self::assertTrue(LocalizedText::of(['a' => '1', 'b' => '2'])->equals(LocalizedText::of(['b' => '2', 'a' => '1'])));
        self::assertFalse(LocalizedText::of(['a' => '1'])->equals(LocalizedText::of(['a' => '2'])));
    }
}
