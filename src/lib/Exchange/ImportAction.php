<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Exchange;

/**
 * What an import did to a menu (in a dry run: what it would do).
 *
 * @internal
 */
enum ImportAction: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Unchanged = 'unchanged';
    case Failed = 'failed';
    /** Not imported because `strict` refused the whole file. */
    case Skipped = 'skipped';
}
