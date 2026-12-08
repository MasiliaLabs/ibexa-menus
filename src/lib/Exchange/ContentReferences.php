<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Exchange;

/**
 * How a menu document names what is outside of the menus: a content or a location by its remote id, which is the same on every
 * environment (the ids are not).
 *
 * @internal
 */
interface ContentReferences
{
    /** The id of the content that has this remote id; null when there is none, or it cannot be read. */
    public function contentId(string $remoteId): ?int;

    /** The id of the location that has this remote id; null when there is none, or it cannot be read. */
    public function locationId(string $remoteId): ?int;

    /** The remote id of the content that has this id; null when there is no such content, or it cannot be read. */
    public function contentRemoteId(int $id): ?string;

    /** The remote id of the location that has this id; null when there is no such location, or it cannot be read. */
    public function locationRemoteId(int $id): ?string;
}
