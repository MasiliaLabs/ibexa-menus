<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Exchange;

/**
 * @internal
 */
final readonly class CheckFinding
{
    public const string CONTENT_ID_MISSING = 'content_id_missing';
    public const string CONTENT_ID_MISMATCH = 'content_id_mismatch';
    public const string CONTENT_GONE = 'content_gone';
    public const string NO_CONTENT = 'no_content';
    public const string LEGACY_NAME = 'legacy_name';

    /**
     * @param bool $fixable  `--fix` repairs it
     * @param bool $blocking the menu is wrong (not only old): the check fails
     */
    public function __construct(
        public string $code,
        public int $menuId,
        public int $itemId,
        public string $message,
        public bool $fixable,
        public bool $blocking,
    ) {
    }
}
