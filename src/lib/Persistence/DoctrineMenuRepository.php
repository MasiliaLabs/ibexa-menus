<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Persistence;

use Doctrine\ORM\EntityManagerInterface;
use Masilia\IbexaMenus\Persistence\Entity\Menu;
use Masilia\IbexaMenus\Persistence\Entity\MenuItem;

/**
 * The menus in the database, through the entity manager.
 *
 * @internal
 */
final readonly class DoctrineMenuRepository implements MenuRepository
{
    public function __construct(private EntityManagerInterface $entities)
    {
    }

    public function menus(): array
    {
        return $this->entities->getRepository(Menu::class)->findBy([], ['name' => 'ASC', 'id' => 'ASC']);
    }

    public function itemCounts(): array
    {
        /** @var list<array{menu: int|string, items: int|string}> $rows */
        $rows = $this->entities->createQueryBuilder()
            ->select('IDENTITY(i.menu) AS menu', 'COUNT(i.id) AS items')
            ->from(MenuItem::class, 'i')
            ->groupBy('i.menu')
            ->getQuery()
            ->getArrayResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['menu']] = (int) $row['items'];
        }

        return $counts;
    }

    public function menu(int $id): ?Menu
    {
        return $this->entities->find(Menu::class, $id);
    }

    public function menuByRemoteId(string $remoteId): ?Menu
    {
        return $this->entities->getRepository(Menu::class)->findOneBy(['remoteId' => $remoteId]);
    }

    public function menuByTypeAndRoot(string $type, int $rootLocationId): ?Menu
    {
        return $this->entities->getRepository(Menu::class)->findOneBy(['type' => $type, 'rootLocationId' => $rootLocationId]);
    }

    public function items(Menu $menu): array
    {
        return $this->entities->getRepository(MenuItem::class)->findBy(['menu' => $menu], ['position' => 'ASC', 'id' => 'ASC']);
    }

    public function itemRemoteIdTaken(string $remoteId): bool
    {
        return $this->entities->getRepository(MenuItem::class)->findOneBy(['remoteId' => $remoteId]) instanceof MenuItem;
    }

    public function add(Menu|MenuItem $entity): void
    {
        $this->entities->persist($entity);
    }

    public function remove(Menu|MenuItem $entity): void
    {
        $this->entities->remove($entity);
    }

    public function flush(): void
    {
        $this->entities->flush();
    }

    public function transactional(callable $work): mixed
    {
        return $this->entities->wrapInTransaction($work);
    }
}
