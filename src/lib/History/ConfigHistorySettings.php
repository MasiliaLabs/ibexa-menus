<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\History;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;

/**
 * The size of the history from the configuration of the siteaccess that saves the menu (`masilia_ibexa_menus.system.<scope>.history_size`).
 *
 * @internal
 */
final readonly class ConfigHistorySettings implements HistorySettings
{
    public function __construct(private ConfigResolverInterface $config)
    {
    }

    public function size(): int
    {
        return max(0, (int) $this->config->getParameter('history_size', 'masilia_ibexa_menus'));
    }
}
