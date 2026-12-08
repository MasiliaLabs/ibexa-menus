<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Twig;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Masilia\IbexaMenus\Placement\ContentPlacement;
use Masilia\IbexaMenus\Placement\ContentPlacements;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `masilia_content_menus(contentId)` in a template of the admin: the menus that the content is in now, for its field `menuitem`.
 *
 * @internal
 */
final class PlacementExtension extends AbstractExtension
{
    public function __construct(
        private readonly ContentPlacements $placements,
        private readonly ConfigResolverInterface $config,
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('masilia_content_menus', $this->of(...))];
    }

    /** @return list<ContentPlacement> */
    public function of(int $contentId): array
    {
        /** @var list<string> $languages */
        $languages = (array) $this->config->getParameter('languages');

        return $this->placements->of($contentId, $languages);
    }
}
