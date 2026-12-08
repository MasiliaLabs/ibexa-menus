<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Persistence\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * A menu of a site. The table is the one the menu manager of Novactive created: it keeps its name and its rows.
 *
 * @internal
 */
#[ORM\Entity]
#[ORM\Table(name: 'menu_manager_menu')]
#[ORM\UniqueConstraint(name: 'menu_manager_menu_remote_id_uq', columns: ['remote_id'])]
#[ORM\UniqueConstraint(name: 'menu_manager_menu_type_root_uq', columns: ['type', 'root_location_id'])]
class Menu
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    // The column accepts NULL (the rows of the first version could have none): a menu made here always has one.
    #[ORM\Column(name: 'remote_id', type: 'string', length: 255, nullable: true)]
    private ?string $remoteId;

    public function __construct(
        #[ORM\Column(name: 'name', type: 'string', length: 255)]
        private string $name,
        #[ORM\Column(name: 'type', type: 'string', length: 255, nullable: true)]
        private ?string $type = null,
        #[ORM\Column(name: 'root_location_id', type: 'integer', nullable: true)]
        private ?int $rootLocationId = null,
        ?string $remoteId = null,
    ) {
        $this->remoteId = $remoteId ?? bin2hex(random_bytes(16));
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function remoteId(): string
    {
        return $this->remoteId ?? '';
    }

    public function name(): string
    {
        return $this->name;
    }

    public function type(): ?string
    {
        return $this->type;
    }

    public function rootLocationId(): ?int
    {
        return $this->rootLocationId;
    }

    public function change(string $name, ?string $type, ?int $rootLocationId): void
    {
        $this->name = $name;
        $this->type = $type;
        $this->rootLocationId = $rootLocationId;
    }
}
