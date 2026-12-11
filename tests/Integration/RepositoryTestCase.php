<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Integration;

use Doctrine\DBAL\Platforms\SQLitePlatform;
use Ibexa\Contracts\Core\Repository\Values\Content\Content;
use Ibexa\Contracts\Core\Repository\Values\User\User;
use Ibexa\Contracts\Core\Test\IbexaKernelTestCase;
use Ibexa\Contracts\Core\Test\IbexaTestKernel;
use LogicException;

/**
 * Ibexa's own test kernel (SQLite in memory, the core schema and fixtures, no bundle of ours): what the menus read of the repository is
 * checked against the real services, as an administrator unless the test says otherwise.
 */
abstract class RepositoryTestCase extends IbexaKernelTestCase
{
    protected const int CONTENT_TREE_ROOT_ID = 2;
    private const int USERS_GROUP_LOCATION_ID = 5;

    protected static function getKernelClass(): string
    {
        return IbexaTestKernel::class;
    }

    /** @var callable|null the exception handler that was there before the kernel booted */
    private $exceptionHandler;

    protected function setUp(): void
    {
        $this->exceptionHandler = self::currentExceptionHandler();
        self::bootKernel();
        // The schema import drops and recreates the tables of Ibexa: it only ever runs on a throw-away SQLite database.
        if (!self::getDoctrineConnection()->getDatabasePlatform() instanceof SQLitePlatform) {
            throw new LogicException('The integration tests need DATABASE_URL=sqlite://:memory: (phpunit.xml.dist sets it): refusing to import a schema into another database.');
        }
        self::loadSchema();
        self::loadFixtures();
        self::setAdministratorUser();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        // The oldest FrameworkBundle that we allow registers an exception handler when it boots and does not remove it on shutdown:
        // PHPUnit would call each of these tests risky.
        for ($i = 0; $i < 10 && self::currentExceptionHandler() !== $this->exceptionHandler; ++$i) {
            restore_exception_handler();
        }
    }

    private static function currentExceptionHandler(): ?callable
    {
        $current = set_exception_handler(static fn (): null => null);
        restore_exception_handler();

        return $current;
    }

    /** @param array<string, string> $names by language */
    protected function createFolder(array $names, int $parentLocationId = self::CONTENT_TREE_ROOT_ID, bool $publish = true): Content
    {
        $contents = self::getContentService();
        $struct = $contents->newContentCreateStruct(self::getContentTypeService()->loadContentTypeByIdentifier('folder'), (string) array_key_first($names));
        foreach ($names as $language => $name) {
            $struct->setField('name', $name, $language);
        }
        $draft = $contents->createContent($struct, [self::getLocationService()->newLocationCreateStruct($parentLocationId)]);

        return $publish ? $contents->publishVersion($draft->getVersionInfo()) : $draft;
    }

    /** A user whose group has no role: it may read nothing. */
    protected function createUserWithoutRole(string $login): User
    {
        $users = self::getUserService();
        $parent = $users->loadUserGroup(self::getLocationService()->loadLocation(self::USERS_GROUP_LOCATION_ID)->getContentInfo()->getId());
        $groupStruct = $users->newUserGroupCreateStruct('eng-GB');
        $groupStruct->setField('name', 'Group without a role');
        $group = $users->createUserGroup($groupStruct, $parent);
        $struct = $users->newUserCreateStruct($login, $login.'@example.invalid', 'secret', 'eng-GB');
        $struct->enabled = true;
        $struct->setField('first_name', 'Nobody');
        $struct->setField('last_name', 'Withrole');

        return $users->createUser($struct, [$group]);
    }
}
