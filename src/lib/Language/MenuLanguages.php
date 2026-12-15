<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Language;

use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\IbexaMenus\Scope\MenuReach;
use Masilia\IbexaMenus\Scope\Scopes;

/**
 * The languages a menu is written in: those that its scope shows. A menu for a siteaccess is written in the languages of that siteaccess, a
 * menu for a site in those of the siteaccesses of the site, a menu for every site in all of them. The siteaccess is the only thing that
 * chooses a language, as for the content of the site: its `languages` (its own language and the fallbacks) are the only fallback there is.
 *
 * What the repository has not enabled is never offered, and a scope with no language that the repository has enabled is written in all of the
 * enabled ones (a menu always has a language to be written in).
 *
 * @internal
 */
final readonly class MenuLanguages
{
    private MenuReach $reach;

    public function __construct(private Languages $enabled, Scopes $scopes)
    {
        $this->reach = new MenuReach($scopes);
    }

    /**
     * The languages of a scope, in the order of the repository: those that a text meant for every language is written under.
     *
     * @param int|null $root the root of a menu of before the scopes (a root, no scope): read as the sites that have it
     *
     * @return list<string>
     */
    public function forScope(?string $scope, ?int $root = null): array
    {
        $enabled = $this->enabled->codes();
        $shown = $this->shownBy($scope, $root);
        $codes = array_values(array_filter($enabled, static fn (string $code): bool => \in_array($code, $shown, true)));

        return $codes === [] ? $enabled : $codes;
    }

    /**
     * The languages that the editor offers for a menu: those of its scope, then the other enabled languages in which one of its items already
     * has a text (so that no text of the menu becomes unreachable, whatever scope it was given).
     *
     * @param list<Item> $items
     *
     * @return list<string>
     */
    public function forEditor(?string $scope, ?int $root, array $items): array
    {
        $codes = $this->forScope($scope, $root);
        $used = [];
        $this->collect($items, $used);

        $extra = array_values(array_filter($this->enabled->codes(), static fn (string $code): bool => isset($used[$code]) && !\in_array($code, $codes, true)));

        return [...$codes, ...$extra];
    }

    /** @return list<string> */
    private function shownBy(?string $scope, ?int $root): array
    {
        $shown = [];
        foreach ($this->reach->siteaccesses($scope, $root) as $siteaccess) {
            array_push($shown, ...$this->reach->languagesOf($siteaccess));
        }

        return $shown;
    }

    /**
     * @param list<Item>         $items
     * @param array<string,true> $used
     */
    private function collect(array $items, array &$used): void
    {
        foreach ($items as $item) {
            foreach ([$item->name, $item->url] as $text) {
                foreach (array_keys($text->toArray()) as $language) {
                    if ($language !== LocalizedText::ANY) {
                        $used[$language] = true;
                    }
                }
            }
            $this->collect($item->children, $used);
        }
    }
}
