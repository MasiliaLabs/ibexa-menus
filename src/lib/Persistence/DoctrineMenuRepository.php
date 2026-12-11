<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Persistence;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Masilia\IbexaMenus\Persistence\Entity\Menu;
use Masilia\IbexaMenus\Persistence\Entity\MenuItem;
use Masilia\IbexaMenus\Persistence\Entity\MenuRevision;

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
        return $this->entities->getRepository(Menu::class)->findOneBy(['type' => $type, 'rootLocationId' => $rootLocationId, 'scope' => null]);
    }

    public function menuByTypeAndScope(string $type, ?string $scope): ?Menu
    {
        return $this->entities->getRepository(Menu::class)->findOneBy($scope === null ? ['type' => $type, 'scope' => null, 'rootLocationId' => null] : ['type' => $type, 'scope' => $scope]);
    }

    public function menuForUpdate(int $id): ?Menu
    {
        $menu = $this->entities->getRepository(Menu::class)->find($id, LockMode::PESSIMISTIC_WRITE);
        if ($menu instanceof Menu) {
            // A menu that this entity manager already held may be older than what another save wrote while this one waited.
            $this->entities->refresh($menu);
        }

        return $menu;
    }

    public function itemCount(Menu $menu): int
    {
        return (int) $this->entities->createQueryBuilder()
            ->select('COUNT(i.id)')
            ->from(MenuItem::class, 'i')
            ->where('i.menu = :menu')
            ->setParameter('menu', $menu)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function items(Menu $menu): array
    {
        return $this->entities->getRepository(MenuItem::class)->findBy(['menu' => $menu], ['position' => 'ASC', 'id' => 'ASC']);
    }

    public function revisionRows(Menu $menu): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->entities->createQueryBuilder()
            ->select('r.id AS id', 'r.createdAt AS createdAt', 'r.userId AS userId', 'r.version AS version', 'r.summary AS summary')
            ->from(MenuRevision::class, 'r')
            ->where('r.menu = :menu')
            ->setParameter('menu', $menu)
            ->orderBy('r.id', 'DESC')
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'createdAt' => $row['createdAt'] instanceof DateTimeImmutable ? $row['createdAt'] : new DateTimeImmutable((string) $row['createdAt']),
            'userId' => $row['userId'] === null ? null : (int) $row['userId'],
            'version' => (string) $row['version'],
            'summary' => (string) $row['summary'],
        ], $rows);
    }

    public function revisionIds(Menu $menu): array
    {
        return array_values(array_map(intval(...), $this->entities->createQueryBuilder()
            ->select('r.id')
            ->from(MenuRevision::class, 'r')
            ->where('r.menu = :menu')
            ->setParameter('menu', $menu)
            ->orderBy('r.id', 'DESC')
            ->getQuery()
            ->getSingleColumnResult()));
    }

    public function revision(int $id): ?MenuRevision
    {
        return $this->entities->getRepository(MenuRevision::class)->find($id);
    }

    public function addRevision(MenuRevision $revision): void
    {
        $this->entities->persist($revision);
    }

    public function removeRevisions(Menu $menu, ?array $ids): void
    {
        if ($ids === []) {
            return;
        }
        $query = $this->entities->createQueryBuilder()
            ->delete(MenuRevision::class, 'r')
            ->where('r.menu = :menu')
            ->setParameter('menu', $menu);
        if ($ids !== null) {
            $query->andWhere('r.id IN (:ids)')->setParameter('ids', $ids, ArrayParameterType::INTEGER);
        }
        $query->getQuery()->execute();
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
