<?php

declare(strict_types=1);

namespace Automation;

use Pterodactyl\Contracts\Files\CopiesFiles;
use Pterodactyl\Contracts\Files\DeletesFiles;
use Pterodactyl\Contracts\Files\ReadsFileContents;
use Pterodactyl\Contracts\Files\RenamesFiles;
use Pterodactyl\Contracts\Files\WritesFileContents;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Exceptions\Http\Server\FileSizeTooLargeException;
use Pterodactyl\Models\Server;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Writes, copies, moves and renames files of a server, with what the panel itself does for these buttons, so the panel's records name each of it.
 * What lies in the way is only replaced when the rule says so, and a folder never is.
 */
final class Handling
{
    /** Bytes of a file to which something is added: it is read and written anew. */
    private const int ADD = 512 * 1024;

    /** Bytes of a file that is copied. It needs that much room twice when it goes to a place where something lies. */
    public const int COPY = 1024 * 1024 * 1024;

    /** {date} and {time} in a name, in UTC and in signs that every disk takes. */
    public static function named(string $path, \DateTimeInterface $now): string
    {
        $now = \DateTimeImmutable::createFromInterface($now)->setTimezone(new \DateTimeZone('UTC'));

        return strtr($path, ['{date}' => $now->format('Y-m-d'), '{time}' => $now->format('H-i-s')]);
    }

    /** @return int bytes of what stands there now */
    public static function write(Server $server, string $path, string $how, string $text): int
    {
        $there = Paths::find($server, $path);
        self::file($there, mayMiss: true);
        if ($how === 'add' && $there !== null) {
            throw_if($there['size'] > self::ADD, new Refused('too_big'));
            $before = self::told(fn (): string => app(ReadsFileContents::class)->read($server, "/$path", self::ADD));
            $text = $before.($before === '' || str_ends_with($before, "\n") ? '' : "\n").$text;
        }
        if ($how === 'add' && ! str_ends_with($text, "\n")) {
            $text .= "\n";
        }
        self::told(fn () => app(WritesFileContents::class)->write($server, "/$path", $text));

        return strlen($text);
    }

    /**
     * The node makes a copy beside the file under a name of its own, and goes on with it when the panel has stopped waiting. So this only begins, and
     * settle() finds the copy and moves it to where it belongs.
     *
     * @return array{size: int, before: list<string>, last: int} what settle() has to know
     */
    public static function copy(Server $server, string $from, string $to, bool $replace): array
    {
        $source = Paths::find($server, $from);
        self::file($source);
        throw_if($source['size'] > self::COPY, new Refused('too_big'));
        self::free($server, $to, $replace);
        $before = array_map(strval(...), array_keys(self::copies($server, $from)));
        try {
            self::told(fn () => app(CopiesFiles::class)->copy($server, "/$from"));
        } catch (Refused $problem) {
            throw_if($problem->getMessage() !== 'unsure', $problem);
        }

        return ['size' => $source['size'], 'before' => $before, 'last' => -1];
    }

    /** @param array{size: int, before: list<string>, last: int} $state @return bool false: the node is still at it, ask again a little later */
    public static function settle(Server $server, string $from, string $to, bool $replace, array &$state): bool
    {
        $new = array_diff_key(self::copies($server, $from), array_flip($state['before']));
        $size = $new === [] ? -1 : reset($new);
        // It is whole when it is as large as the file was, or, when the file changed on the way, when it does not grow any more.
        if ($size < 0 || $size !== $state['size'] && $size !== $state['last']) {
            $state['last'] = $size;

            return false;
        }
        $copy = ltrim(self::folder($from).'/'.array_key_first($new), '/');
        try {
            self::clear($server, $to, $replace);
            self::told(fn () => app(RenamesFiles::class)->rename($server, '/', [['from' => $copy, 'to' => $to]]));
        } catch (Refused $problem) {
            // Our own copy is not left lying about.
            rescue(fn () => app(DeletesFiles::class)->delete($server, '/', [$copy]), report: false);
            throw $problem;
        }

        return true;
    }

    public static function move(Server $server, string $from, string $to, bool $replace): void
    {
        $source = Paths::find($server, $from);
        throw_if($source === null, new Refused('no_file'));
        throw_if(Paths::link($source), new Refused('link'));
        self::free($server, $to, $replace);
        self::clear($server, $to, $replace);
        self::told(fn () => app(RenamesFiles::class)->rename($server, '/', [['from' => $from, 'to' => $to]]));
    }

    /** Whether something may lie where a file is to go. */
    public static function free(Server $server, string $to, bool $replace): bool
    {
        $there = Paths::find($server, $to);
        throw_if($there !== null && ! $replace, new Refused('exists'));
        self::file($there, mayMiss: true);

        return $there !== null;
    }

    private static function clear(Server $server, string $to, bool $replace): void
    {
        if (self::free($server, $to, $replace)) {
            self::told(fn () => app(DeletesFiles::class)->delete($server, '/', [$to]));
        }
    }

    /** @param array<string, mixed>|null $one */
    public static function file(?array $one, bool $mayMiss = false): void
    {
        if ($one === null) {
            throw_unless($mayMiss, new Refused('no_file'));

            return;
        }
        throw_if(Paths::link($one), new Refused('link'));
        throw_if($one['directory'], new Refused('is_folder'));
    }

    private static function folder(string $path): string
    {
        return str_contains($path, '/') ? substr($path, 0, (int) strrpos($path, '/')) : '';
    }

    /** What lies beside a file and is called like a copy of it: "name copy.txt", "name copy 1.txt". @return array<array-key, int> names and sizes */
    private static function copies(Server $server, string $path): array
    {
        $stem = explode('.', basename($path))[0];
        $all = [];
        try {
            foreach (Listing::each($server, '/'.self::folder($path)) as $one) {
                if ($one['file'] && ! Paths::link($one) && str_starts_with($one['name'], $stem) && str_contains($one['name'], ' copy')) {
                    $all[$one['name']] = $one['size'];
                }
            }
        } catch (DaemonConnectionException) {
            throw new Refused('node');
        }

        return $all;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $do
     * @return T
     */
    private static function told(callable $do): mixed
    {
        try {
            return $do();
        } catch (FileSizeTooLargeException) {
            throw new Refused('too_big');
        } catch (DaemonConnectionException $problem) {
            // The node said no and why: nothing was done. Without an answer nobody knows.
            throw new Refused(match (true) {
                $problem->getStatusCode() === 403 => 'closed',
                in_array($problem->getStatusCode(), [400, 404, 409, 422], true) => 'refused',
                default => 'unsure',
            });
        } catch (HttpException $problem) {
            throw $problem->getStatusCode() === 403 ? new Refused('closed') : $problem;
        }
    }
}
