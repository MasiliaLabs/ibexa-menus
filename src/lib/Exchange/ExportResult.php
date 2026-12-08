<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Exchange;

/**
 * What an export gives: the document, and what could not be written as a remote id (the file then holds the id of this environment, which
 * means nothing on another one).
 *
 * @internal
 */
final readonly class ExportResult
{
    /**
     * @param array<string, mixed> $document
     * @param list<string>         $warnings
     */
    public function __construct(public array $document, public array $warnings)
    {
    }
}
