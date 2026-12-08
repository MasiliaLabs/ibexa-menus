<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMenus\Value;

use LogicException;

/**
 * A text that exists in several languages (the name or the address of an item), as language code => text.
 *
 * It reads what the first versions of the table stored: a JSON object keyed by language code, or a plain string that was meant for
 * every language. It always writes a JSON object keyed by real language codes.
 */
final readonly class LocalizedText
{
    /** The key of a text that was stored as a plain string: it stands for every language until it is expanded. */
    public const string ANY = '*';

    /** @param array<string, string> $texts language code => text, none of them empty */
    private function __construct(private array $texts)
    {
    }

    public static function empty(): self
    {
        return new self([]);
    }

    /**
     * @param array<string, string> $texts language code => text; an empty text is no text
     */
    public static function of(array $texts): self
    {
        $kept = [];
        foreach ($texts as $language => $text) {
            if (trim($text) !== '') {
                $kept[$language] = $text;
            }
        }

        return new self($kept);
    }

    /** What the column holds: null or empty, a JSON object keyed by language code, or a plain string (the oldest rows). */
    public static function fromStorage(?string $stored): self
    {
        if ($stored === null || trim($stored) === '') {
            return self::empty();
        }

        $decoded = json_decode($stored, true);
        if (is_array($decoded)) {
            if ($decoded === []) {
                return self::empty();
            }
            if (!array_is_list($decoded)) {
                $texts = [];
                foreach ($decoded as $language => $text) {
                    if (is_string($text)) {
                        $texts[(string) $language] = $text;
                    }
                }

                return self::of($texts);
            }
        }

        // Not an object: the text itself ("Home", but also "2024" or "[1]", which are valid JSON and still just a name).
        return new self([self::ANY => $stored]);
    }

    /**
     * What the column should hold: a JSON object keyed by language code, or null for no text.
     *
     * @throws LogicException when a text is still meant for "every language": expandedTo() says which they are
     */
    public function toStorage(): ?string
    {
        if ($this->texts === []) {
            return null;
        }
        if (isset($this->texts[self::ANY])) {
            throw new LogicException('A text for every language has no language code to be stored under: call expandedTo() first.');
        }

        return json_encode($this->texts, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * The text meant for every language becomes the text of each of these languages that has none of its own.
     *
     * @param list<string> $languages
     */
    public function expandedTo(array $languages): self
    {
        if (!isset($this->texts[self::ANY])) {
            return $this;
        }

        $texts = $this->texts;
        $any = $texts[self::ANY];
        unset($texts[self::ANY]);
        foreach ($languages as $language) {
            $texts[$language] ??= $any;
        }

        return new self($texts);
    }

    /** The text of a language, or the text meant for every language. */
    public function get(string $language): ?string
    {
        return $this->texts[$language] ?? $this->texts[self::ANY] ?? null;
    }

    /**
     * The text of the first of these languages that has one (the languages of the siteaccess, by priority), then the text meant for
     * every language.
     *
     * @param list<string> $languages
     */
    public function resolve(array $languages): ?string
    {
        foreach ($languages as $language) {
            if (isset($this->texts[$language])) {
                return $this->texts[$language];
            }
        }

        return $this->texts[self::ANY] ?? null;
    }

    /** The same text with this language changed; null or an empty text removes it. */
    public function with(string $language, ?string $text): self
    {
        $texts = $this->texts;
        if ($text === null || trim($text) === '') {
            unset($texts[$language]);
        } else {
            $texts[$language] = $text;
        }

        return new self($texts);
    }

    public function isEmpty(): bool
    {
        return $this->texts === [];
    }

    /** @return array<string, string> */
    public function toArray(): array
    {
        return $this->texts;
    }

    /** @return list<string> */
    public function languages(): array
    {
        return array_keys($this->texts);
    }

    public function equals(self $other): bool
    {
        $mine = $this->texts;
        $theirs = $other->texts;
        ksort($mine);
        ksort($theirs);

        return $mine === $theirs;
    }
}
