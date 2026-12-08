<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Support;

use Masilia\IbexaMenus\Exchange\ContentReferences;

/** The remote ids that a test knows. */
final readonly class FixedContentReferences implements ContentReferences
{
    /**
     * @param array<string, int> $contents
     * @param array<string, int> $locations
     */
    public function __construct(private array $contents = ['about' => 184, 'team' => 12], private array $locations = ['home' => 62, 'other-site' => 313])
    {
    }

    public function contentId(string $remoteId): ?int
    {
        return $this->contents[$remoteId] ?? null;
    }

    public function locationId(string $remoteId): ?int
    {
        return $this->locations[$remoteId] ?? null;
    }

    public function contentRemoteId(int $id): ?string
    {
        $found = array_search($id, $this->contents, true);

        return $found === false ? null : (string) $found;
    }

    public function locationRemoteId(int $id): ?string
    {
        $found = array_search($id, $this->locations, true);

        return $found === false ? null : (string) $found;
    }
}
