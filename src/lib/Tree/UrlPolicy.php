<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tree;

/**
 * Which addresses a link may have. A menu is shown to every visitor, so an address that runs a script (javascript:, data:…) is refused
 * whatever way it is written: only a path, an anchor, or http, https, mailto and tel. A path is a `/` that is not followed by another `/`:
 * `//host/path` is an address on another host (a browser takes it for one), and so is `/\host`, because browsers read a backslash as a slash.
 *
 * @internal
 */
final class UrlPolicy
{
    /** @var list<string> */
    public const array SCHEMES = ['http', 'https', 'mailto', 'tel'];

    public function isAllowed(string $url): bool
    {
        $url = trim($url);
        if ($url === '') {
            return true;
        }
        // A control character or a space inside is how a scheme is hidden ("java\tscript:").
        if (preg_match('/[\x00-\x1F\x7F\s]/', $url) === 1) {
            return false;
        }
        if ($url[0] === '/') {
            return !isset($url[1]) || ($url[1] !== '/' && $url[1] !== '\\');
        }
        if ($url[0] === '#') {
            return true;
        }

        return preg_match('/^([a-z][a-z0-9+.\-]*):/i', $url, $found) === 1 && in_array(strtolower($found[1]), self::SCHEMES, true);
    }
}
