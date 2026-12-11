<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Exchange;

/**
 * A menu as a migration (or an import file) writes it: only the keys that were written are kept, because a key that is not there leaves
 * what the menu has, while a key that is null clears it (`scope: null` is a menu for every site).
 *
 *   name, type, remote_id, scope (a site group, a siteaccess, or null for every site) | root_location_id | root_location_remote_id
 *   (`scope` is what a menu is for; a root alone is a menu of before the scopes)
 *   items: a list of { remote_id, kind (link|container|content), name, url, content: { remote_id | id }, target, active, children }
 *
 * A text (name, url) is a string for every language, or an object with one string for each language.
 *
 * @internal
 */
final readonly class MenuDocument
{
    private const array HEADER = ['name', 'type', 'remote_id', 'scope', 'root_location_id', 'root_location_remote_id'];

    /**
     * @param array<string, mixed> $header the header keys that were written
     * @param array<mixed>|null    $items  null when the document does not say what the items are
     */
    public function __construct(public array $header, public ?array $items)
    {
    }

    /** @param array<array-key, mixed> $data */
    public static function fromArray(array $data): self
    {
        $header = [];
        foreach (self::HEADER as $key) {
            if (\array_key_exists($key, $data)) {
                $header[$key] = $data[$key];
            }
        }
        $items = $data['items'] ?? null;

        return new self($header, \is_array($items) ? $items : null);
    }

    public function has(string $key): bool
    {
        return \array_key_exists($key, $this->header);
    }

    public function get(string $key): mixed
    {
        return $this->header[$key] ?? null;
    }
}
