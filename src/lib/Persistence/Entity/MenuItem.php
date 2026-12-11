<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Persistence\Entity;

use Doctrine\ORM\Mapping as ORM;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;

/**
 * An item of a menu: a link, a group or a content. One table holds the three, told apart by the discriminator column, whose values
 * are the ones Doctrine chose for the first version of the table (see {@see ItemKind}).
 *
 * The tree is the parent link and the position among the siblings. Nothing cascades: the service deletes what it removes.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'menu_manager_menu_item')]
#[ORM\Index(name: 'menu_manager_menu_item_content_id_idx', columns: ['content_id'])]
#[ORM\Index(name: 'menu_manager_menu_item_tree_idx', columns: ['menu_id', 'parent_id', 'position'])]
#[ORM\UniqueConstraint(name: 'menu_manager_menu_item_remote_id_uq', columns: ['remote_id'])]
#[ORM\InheritanceType('SINGLE_TABLE')]
#[ORM\DiscriminatorColumn(name: 'type', type: 'string')]
#[ORM\DiscriminatorMap([
    ItemKind::Link->value => LinkMenuItem::class,
    ItemKind::Content->value => ContentMenuItem::class,
    ItemKind::Container->value => ContainerMenuItem::class,
])]
abstract class MenuItem
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(name: 'name', type: 'text', length: 65535, nullable: true)]
    private ?string $name = null;

    // longtext: the address of a link can be long; "content:<id>" for a content (kept next to content_id, which is what is searched).
    #[ORM\Column(name: 'url', type: 'text', nullable: true)]
    private ?string $url = null;

    #[ORM\Column(name: 'target', type: 'string', length: 255, nullable: true)]
    private ?string $target = null;

    // JSON: {} or {"active": false}. Other keys that an older version wrote are kept as they are.
    #[ORM\Column(name: 'options', type: 'text')]
    private string $options = '[]';

    // Only a content item has one: it is what the lookup "where is this content in the menus" searches (url is a text column).
    #[ORM\Column(name: 'content_id', type: 'integer', nullable: true)]
    private ?int $contentId = null;

    // The column accepts NULL (the rows of the first version could have none): an item made here always has one.
    #[ORM\Column(name: 'remote_id', type: 'string', length: 255, nullable: true)]
    private ?string $remoteId;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Menu::class)]
        #[ORM\JoinColumn(name: 'menu_id', referencedColumnName: 'id', nullable: false)]
        private Menu $menu,
        #[ORM\ManyToOne(targetEntity: self::class)]
        #[ORM\JoinColumn(name: 'parent_id', referencedColumnName: 'id', nullable: true)]
        private ?self $parent = null,
        #[ORM\Column(name: 'position', type: 'integer')]
        private int $position = 0,
        ?string $remoteId = null,
    ) {
        $this->remoteId = $remoteId ?? bin2hex(random_bytes(16));
    }

    abstract public function kind(): ItemKind;

    public function id(): ?int
    {
        return $this->id;
    }

    public function remoteId(): string
    {
        return $this->remoteId ?? '';
    }

    public function menu(): Menu
    {
        return $this->menu;
    }

    public function parent(): ?self
    {
        return $this->parent;
    }

    public function position(): int
    {
        return $this->position;
    }

    public function moveTo(?self $parent, int $position): void
    {
        $this->parent = $parent;
        $this->position = $position;
    }

    /** The label (for a content: what replaces the name of the content, empty: the name of the content). */
    public function name(): LocalizedText
    {
        return LocalizedText::fromStorage($this->name);
    }

    public function url(): LocalizedText
    {
        return LocalizedText::fromStorage($this->url);
    }

    public function target(): ?string
    {
        return $this->target;
    }

    public function isActive(): bool
    {
        return ($this->decodedOptions()['active'] ?? true) !== false;
    }

    public function contentId(): ?int
    {
        return $this->contentId;
    }

    /**
     * What the editor says about the item. The texts must be storable (no text "for every language": expand it to the languages first).
     */
    public function describe(LocalizedText $name, LocalizedText $url, ?string $target, bool $active): void
    {
        $this->name = $name->toStorage();
        $this->url = $url->toStorage();
        $this->target = $target;

        $options = $this->decodedOptions();
        if ($active) {
            unset($options['active']);
        } else {
            $options['active'] = false;
        }
        $this->options = json_encode($options, JSON_THROW_ON_ERROR);
    }

    /** What the url column holds, as it is stored. */
    protected function storedUrl(): ?string
    {
        return $this->url;
    }

    protected function pointToContent(?int $contentId, ?string $url): void
    {
        $this->contentId = $contentId;
        $this->url = $url;
    }

    /** @return array<string, mixed> */
    private function decodedOptions(): array
    {
        $options = json_decode($this->options, true);

        return is_array($options) ? $options : [];
    }
}
