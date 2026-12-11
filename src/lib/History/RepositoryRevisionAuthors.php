<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\History;

use Ibexa\Contracts\Core\Repository\Exceptions\NotFoundException;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\UserService;
use Ibexa\Contracts\Core\Repository\Values\User\User;

/**
 * The users of the Ibexa repository. The names are read as the system: an editor of menus may not be allowed to read users, and what is shown
 * of them here is the name only.
 *
 * @internal
 */
final readonly class RepositoryRevisionAuthors implements RevisionAuthors
{
    public function __construct(
        private PermissionResolver $permissions,
        private UserService $users,
        private Repository $repository,
    ) {
    }

    public function currentId(): int
    {
        return $this->permissions->getCurrentUserReference()->getUserId();
    }

    public function names(array $ids): array
    {
        $names = [];
        foreach (array_unique($ids) as $id) {
            try {
                $names[$id] = $this->repository->sudo(fn (): string => $this->nameOf($this->users->loadUser($id)));
            } catch (NotFoundException) {
                // A user that was deleted: the revision keeps the number.
            }
        }

        return $names;
    }

    private function nameOf(User $user): string
    {
        $name = $user->getName();

        return $name !== null && $name !== '' ? $name : $user->getLogin();
    }
}
