<?php

declare(strict_types=1);

namespace Automation;

use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Models\Server;

/** The way to a file of a server. It never leads over a link, which may end in a folder that is closed, and never into such a folder. */
final class Paths
{
    /**
     * What lies at this place. Null: nothing.
     *
     * @return array{name: string, size: int, modified: string, directory: bool, file: bool, symlink: bool, mode: string, mime: string}|null
     */
    public static function find(Server $server, string $path): ?array
    {
        throw_if(Shape::closed($path), new Refused('closed'));
        $cut = strrpos($path, '/');
        try {
            $folder = self::folder($server, $cut === false ? '' : substr($path, 0, $cut));

            return $folder === null ? null : self::in($server, $folder, $cut === false ? $path : substr($path, $cut + 1));
        } catch (DaemonConnectionException $problem) {
            throw new Refused(in_array($problem->getStatusCode(), [400, 404], true) ? 'no_folder' : 'node');
        }
    }

    /**
     * The folder as the node wants it, "/" in front. Null: it is not there. Asking for a folder that is not there leaves an error in the log of the
     * node, so the way to it is looked at step by step.
     */
    public static function folder(Server $server, string $folder): ?string
    {
        $at = '/';
        foreach (array_filter(explode('/', $folder), strlen(...)) as $part) {
            $there = self::in($server, $at, $part);
            throw_if($there !== null && self::link($there), new Refused('link'));
            if (! ($there['directory'] ?? false)) {
                return null;
            }
            $at = rtrim($at, '/').'/'.$part;
        }

        return $at;
    }

    /** @return array<string, mixed>|null */
    private static function in(Server $server, string $folder, string $name): ?array
    {
        foreach (Listing::each($server, $folder) as $one) {
            if ($one['name'] === $name) {
                return $one;
            }
        }

        return null;
    }

    /** A link leads somewhere else, also into another folder that is closed. The node says so in two ways. @param array<string, mixed> $one */
    public static function link(array $one): bool
    {
        return ($one['symlink'] ?? false) === true || str_contains((string) ($one['mode'] ?? ''), 'L');
    }
}
