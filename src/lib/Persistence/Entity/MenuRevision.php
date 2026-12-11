<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Persistence\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * What a menu was after one of its saves (or before the first one the history saw: the baseline), so that an editor can see what changed and
 * bring an earlier state back. The tree and the header are stored as JSON, the way {@see \Masilia\IbexaMenus\History\RevisionTree} writes them.
 *
 * The rows go with their menu: the key cascades, so that a menu removed by the console, or by the Novactive bundle after a rollback, takes its
 * history with it.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'menu_manager_menu_revision')]
#[ORM\Index(name: 'menu_manager_menu_revision_menu_idx', columns: ['menu_id', 'id'])]
class MenuRevision
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    /**
     * @param ?int   $userId  who saved it; null for the baseline, which nobody saved
     * @param string $version the version of the menu that this revision is ({@see \Masilia\IbexaMenus\Tree\TreeVersion})
     * @param string $summary JSON: {added, removed, moved, changed, header}
     * @param string $header  JSON: {name, type, scope}
     * @param string $tree    JSON: the items with their ids, kinds, texts, content ids and remote ids
     */
    public function __construct(
        #[ORM\ManyToOne(targetEntity: Menu::class)]
        #[ORM\JoinColumn(name: 'menu_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
        private Menu $menu,
        #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
        private DateTimeImmutable $createdAt,
        #[ORM\Column(name: 'user_id', type: 'integer', nullable: true)]
        private ?int $userId,
        #[ORM\Column(name: 'version', type: 'string', length: 40)]
        private string $version,
        #[ORM\Column(name: 'summary', type: 'text')]
        private string $summary,
        #[ORM\Column(name: 'header', type: 'text')]
        private string $header,
        #[ORM\Column(name: 'tree', type: 'text', length: 4294967295)]
        private string $tree,
    ) {
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function menu(): Menu
    {
        return $this->menu;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function userId(): ?int
    {
        return $this->userId;
    }

    public function version(): string
    {
        return $this->version;
    }

    public function summary(): string
    {
        return $this->summary;
    }

    public function header(): string
    {
        return $this->header;
    }

    public function tree(): string
    {
        return $this->tree;
    }
}
