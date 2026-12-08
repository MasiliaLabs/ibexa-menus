<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMenus\Value;

/** What is wrong with a tree that is refused, and where ("items.0.children.1.url"). */
final readonly class Problem
{
    public function __construct(
        public string $path,
        public string $message,
    ) {
    }
}
