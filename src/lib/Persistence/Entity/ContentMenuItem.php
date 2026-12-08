<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Persistence\Entity;

use Doctrine\ORM\Mapping as ORM;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;

/**
 * A link to a content: its label and its address follow the content.
 *
 * It holds the id of the content twice: in content_id, which is what is searched, and as "content:<id>" in url, which is what the first
 * version of the table stored, so that data written here can still be read by it.
 *
 * @internal
 */
#[ORM\Entity]
class ContentMenuItem extends MenuItem
{
    /** What url holds in front of the id of the content. */
    public const string URL_PREFIX = 'content:';

    public function kind(): ItemKind
    {
        return ItemKind::Content;
    }

    public function pointTo(int $contentId): void
    {
        $this->pointToContent($contentId, self::URL_PREFIX.$contentId);
    }

    /**
     * The content of the item. Rows that were written without content_id (by SQL) still give it, from url.
     */
    public function contentId(): ?int
    {
        $stored = parent::contentId();
        if ($stored !== null) {
            return $stored;
        }

        $url = $this->storedUrl();
        if ($url !== null && str_starts_with($url, self::URL_PREFIX) && ctype_digit($id = substr($url, strlen(self::URL_PREFIX)))) {
            return (int) $id;
        }

        return null;
    }

    /** The address of a content item is the content: what is said about it is the label (the name) and the target. */
    public function describe(LocalizedText $name, LocalizedText $url, ?string $target, bool $active): void
    {
        parent::describe($name, LocalizedText::empty(), $target, $active);

        $contentId = $this->contentId();
        if ($contentId !== null) {
            $this->pointTo($contentId);
        }
    }
}
