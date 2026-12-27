<?php

declare(strict_types=1);

namespace Automation;

use Pterodactyl\Contracts\Files\DeletesFiles;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Models\Server;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Old files in one folder. Only files: no folders, nothing in folders below, no links. */
final class Old
{
    /** At once; what is left comes the next time. */
    public const int MOST = 500;

    /** @param array<string, mixed> $step @return array{files: list<array{name: string, size: int, changed: string}>, more: int} oldest first */
    public static function find(Server $server, array $step): array
    {
        // Rules saved before this was refused, and a preview, come here without the check of Shape.
        throw_if(Shape::closed($step['folder']), new Refused('closed'));
        try {
            $at = Paths::folder($server, $step['folder']);
            throw_if($at === null, new Refused('no_folder'));
            [$old, $count] = self::oldest(Listing::each($server, $at), $step, time(), self::MOST);
        } catch (DaemonConnectionException $problem) {
            throw_if(in_array($problem->getStatusCode(), [400, 404, 500], true), new Refused('no_folder'));

            throw new Refused('node');
        }

        return ['files' => $old, 'more' => $count - count($old)];
    }

    /**
     * Of a folder with tens of thousands of files only what is needed stays in memory: the worker that does this has 128 MB for the whole panel.
     *
     * @param iterable<array<string, mixed>> $all as the node lists them
     * @param array<string, mixed> $step
     * @return array{list<array{name: string, size: int, changed: string}>, int} the oldest ones, and how many there are in all
     */
    public static function oldest(iterable $all, array $step, int $now, int $most): array
    {
        $names = $sizes = $times = [];
        foreach ($all as $one) {
            $changed = strtotime((string) ($one['modified'] ?? ''));
            if (($one['file'] ?? false) === true && ! Paths::link($one) && $changed !== false && self::matches($step['pattern'], (string) $one['name'])) {
                $names[] = (string) $one['name'];
                $sizes[] = (int) ($one['size'] ?? 0);
                $times[] = $changed;
            }
        }
        // The newest last; of two from the same second the one that comes first by name counts as newer.
        array_multisort($times, SORT_ASC, SORT_NUMERIC, $names, SORT_DESC, SORT_STRING, $sizes);
        $count = max(0, count($times) - $step['keep']);
        while ($count > 0 && $times[$count - 1] >= $now - $step['days'] * 86400) {
            $count--;
        }
        $old = [];
        for ($at = 0; $at < min($count, $most); $at++) {
            $old[] = ['name' => $names[$at], 'size' => $sizes[$at], 'changed' => date(DATE_ATOM, $times[$at])];
        }

        return [$old, $count];
    }

    /** "*" is any text, "?" one character; everything else is itself. */
    public static function matches(string $pattern, string $name): bool
    {
        return preg_match('/^'.strtr(preg_quote($pattern, '/'), ['\*' => '.*', '\?' => '.']).'$/iusD', $name) === 1;
    }

    /** @param array<string, mixed> $step @param list<array{name: string, size: int, changed: string}> $files */
    public static function delete(Server $server, array $step, array $files): void
    {
        foreach (array_chunk(array_column($files, 'name'), 100) as $names) {
            try {
                app(DeletesFiles::class)->delete($server, '/'.$step['folder'], $names);
            } catch (DaemonConnectionException) {
                throw new Refused('unsure');
            } catch (HttpException $problem) {
                throw $problem->getStatusCode() === 403 ? new Refused('closed') : $problem;
            }
        }
    }
}
