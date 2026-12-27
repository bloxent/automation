<?php

declare(strict_types=1);

namespace Automation;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Contracts\Servers\SendsServerCommands;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\Node as PanelNode;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** Stops servers nobody uses, by the rules of the panel's owner: watches, warns, stops, and counts what that saved. */
final class Rests
{
    /** Stopped so often in a day and started again each time: somebody wants it on. */
    private const int OFTEN = 3;

    /** Seconds in which something a person did in the panel counts as use. */
    private const int BUSY = 600;

    /** One stop saves at most so much: nobody knows whether the server would have run for weeks. */
    public const int LONGEST = 7 * 86400;

    /** Days the figures go back. */
    public const int DAYS = 30;

    /** Seconds a server may take to go off. */
    private const int CLOSING = 600;

    public static function waits(): bool
    {
        return rescue(fn (): bool => Rest::query()->where('mode', '!=', 'off')->exists() || Sleep::query()->whereNull('ended')->exists(), false, false);
    }

    public static function look(float $until): void
    {
        $rests = Rest::query()->get();
        $open = Sleep::query()->whereNull('ended')->get()->keyBy('server_id');
        $active = $rests->where('mode', '!=', 'off');
        $nodes = PanelNode::query()->when($active->isNotEmpty() && $active->every(fn (Rest $rest): bool => $rest->nodes !== null) && $open->isEmpty(),
            fn ($query) => $query->whereIn('id', $active->pluck('nodes')->flatten()->unique()))->get();
        $seen = Node::all($nodes);
        if ($seen === []) {
            return;
        }
        $was = Quiet::query()->toBase()->get()->keyBy('server_id');
        $time = time();
        $rows = [];
        $ripe = [];
        $gone = [];
        foreach (array_chunk(array_keys($seen), 1000) as $some) {
            $servers = Server::query()->whereIn('uuid', $some)->get(['id', 'uuid', 'egg_id', 'node_id', 'status', 'owner_id', 'name']);
            foreach ($servers as $server) {
                $now = $seen[$server->uuid];
                $before = $was->get($server->id);
                if ($open->has($server->id)) {
                    self::again($open->get($server->id), $now, $time);
                }
                $rest = $active->isEmpty() ? null : Rest::of($rests, $server);
                if ($rest === null || $rest->mode === 'off' || $now['state'] !== 'running' || $server->status !== null) {
                    if ($before !== null && ($before->stay ?? 0) < $time) {
                        $gone[] = $server->id;
                    } elseif ($before !== null) {
                        $rows[] = ['server_id' => $server->id, 'rest_id' => null, 'stay' => $before->stay, 'stay_by' => $before->stay_by] + self::NOTHING;
                    }
                    self::over($open->get($server->id), $time);

                    continue;
                }
                $look = Calm::look((array) $before, $now, $time, $rest->cpu, $rest->net);
                $row = ['server_id' => $server->id, 'rest_id' => $rest->id, 'cpu' => (int) ceil($now['cpu']), // Another rule may give another time than the one people were told.
                    'warned' => $before?->rest_id === $rest->id ? $before->warned : null,
                    'stay' => ($before->stay ?? 0) > $time ? $before->stay : null, 'stay_by' => ($before->stay ?? 0) > $time ? $before->stay_by : null, 'note' => null] + $look;
                if ($row['stay'] !== null) {
                    $row['warned'] = null;
                }
                if ($look['since'] === null) {
                    $row['warned'] = null;
                    self::over($open->get($server->id), $time);
                } elseif ($row['stay'] === null && $time - $look['since'] >= ($rest->minutes - $rest->warn) * 60 - 5) {
                    $ripe[$server->id] = [$rest, $now];
                }
                $rows[$server->id] = $row;
            }
        }
        foreach (array_chunk(array_values($rows), 500) as $some) {
            Quiet::query()->upsert($some, ['server_id'], array_diff(array_keys($some[0]), ['server_id', 'stay', 'stay_by']));
        }
        foreach (array_chunk($gone, 1000) as $some) {
            Quiet::query()->whereIn('server_id', $some)->where(fn ($query) => $query->whereNull('stay')->orWhere('stay', '<', $time))->delete();
        }
        self::ripe($ripe, $rows, $open, $until);
    }

    private const array NOTHING = ['seen' => 0, 'bytes' => 0, 'cpu' => 0, 'net' => null, 'since' => null, 'loud' => null, 'warned' => null, 'note' => null];

    /**
     * Quiet long enough to be warned or stopped. The longest quiet first, and what time does not allow waits for the next minute.
     *
     * @param array<int, array{Rest, array<string, mixed>}> $ripe @param array<int, array<string, mixed>> $rows @param \Illuminate\Support\Collection<int, Sleep> $open
     */
    private static function ripe(array $ripe, array $rows, \Illuminate\Support\Collection $open, float $until): void
    {
        uksort($ripe, fn (int $a, int $b): int => $rows[$a]['since'] <=> $rows[$b]['since']);
        foreach (array_chunk($ripe, 100, true) as $some) {
            $servers = Server::query()->with(['node', 'egg', 'allocation', 'user'])->whereIn('id', array_keys($some))->get()->keyBy('id');
            foreach ($some as $id => [$rest, $now]) {
                if (microtime(true) > $until) {
                    return;
                }
                $server = $servers->get($id);
                if ($server !== null) {
                    rescue(fn () => self::one($server, $rest, $rows[$id], $now, $open->get($id)));
                }
            }
        }
    }

    /** @param array<string, mixed> $row @param array<string, mixed> $now */
    private static function one(Server $server, Rest $rest, array $row, array $now, ?Sleep $open): void
    {
        $time = time();
        $quiet = Quiet::query()->find($server->id);
        // Somebody pressed "stay on" since this look began.
        if ($quiet === null || $quiet->stay !== null && $quiet->stay > $time) {
            return;
        }
        $players = Count::players($server, $server->user);
        if ($players !== null && $players > 0) {
            $quiet->update(['since' => null, 'warned' => null]);

            return;
        }
        if ($server->transfer !== null || self::used($server) || Others::atWork($server) !== null || Run::query()->where('server_id', $server->id)->where('status', 'running')->exists()) {
            $quiet->update(['since' => null, 'warned' => null, 'note' => 'busy']);

            return;
        }
        $full = $time - $row['since'] >= $rest->minutes * 60 - 5;
        if ($rest->mode === 'look') {
            if ($full && $open === null) {
                Sleep::query()->create(['server_id' => $server->id, 'rest_id' => $rest->id, 'real' => false, 'memory' => $now['memory'], 'began' => $time]);
            }

            return;
        }
        if (Sleep::query()->where('server_id', $server->id)->where('real', true)->where('began', '>', $time - 86400)->count() >= self::OFTEN) {
            $quiet->update(['note' => 'often', 'warned' => null]);

            return;
        }
        if ($rest->warn > 0 && $quiet->warned === null) {
            // Taken by one only, before anything is said.
            if (Quiet::query()->whereKey($server->id)->whereNull('warned')->update(['warned' => $time]) === 1) {
                self::warn($server, $rest);
            }

            return;
        }
        if (! $full || $rest->warn > 0 && $time - $quiet->warned < $rest->warn * 60 - 5) {
            return;
        }
        try {
            if (Node::state($server) !== 'running') {
                return;
            }
            // Written first: the word that this was no crash, and the figures, must not be missing when the answer is lost.
            $sleep = Sleep::query()->create(['server_id' => $server->id, 'rest_id' => $rest->id, 'real' => true, 'memory' => $now['memory'], 'began' => $time]);
            Activity::event('server:automation.rest')->subject($server)->property(['name' => $rest->name, 'minutes' => $rest->minutes])->log();
            Daemon::server($server)->power('stop');
            $quiet->update(['since' => null, 'warned' => null]);
        } catch (DaemonConnectionException $problem) {
            // Not known whether it goes off. A server that stays on takes the entry back, see again().
            isset($sleep) && $problem->getStatusCode() < 500 && $sleep->delete();
            $quiet->update(['note' => 'node']);
        }
    }

    private static function warn(Server $server, Rest $rest): void
    {
        if ($rest->say !== null) {
            rescue(fn () => app(SendsServerCommands::class)->send($server, Web::fill($rest->say, ['minutes' => (string) $rest->warn, 'server' => $server->name])), report: false);
        }
        if ($rest->mail) {
            Letter::rest($server, $rest);
        }
    }

    /** Somebody did something here in the panel a moment ago: starts it, writes in the console, changes a file. */
    private static function used(Server $server): bool
    {
        return ActivityLog::query()->where('timestamp', '>', now()->subSeconds(self::BUSY))->whereNotNull('actor_id')
            ->whereHas('subjects', fn ($query) => $query->where('subject_type', $server->getMorphClass())->where('subject_id', $server->id))->exists();
    }

    /** A stopped server that runs again ends what it saved. @param array<string, mixed> $now */
    private static function again(Sleep $sleep, array $now, int $time): void
    {
        if (! $sleep->real || ! in_array($now['state'], ['starting', 'running'], true)) {
            return;
        }
        if (intdiv($now['uptime'], 1000) < $time - $sleep->began) {
            $sleep->update(['ended' => $time]);
        } elseif ($time - $sleep->began > self::CLOSING) {
            // It never went off, so nothing was saved.
            $sleep->delete();
        }
    }

    /** A rule that only watches: from now on it would not be off any more. */
    private static function over(?Sleep $sleep, int $time): void
    {
        if ($sleep !== null && ! $sleep->real && $sleep->ended === null) {
            $sleep->update(['ended' => $time]);
        }
    }

    /**
     * What the rules did in the last month: servers, stops, seconds and byte seconds, for stops and for what a watching rule would have done.
     *
     * @return array<int, array{stops: int, servers: int, hours: float, memory: float, would: array{stops: int, servers: int, hours: float, memory: float}}> memory in GB hours
     */
    public static function saved(): array
    {
        $now = time();
        $seconds = 'least(coalesce(ended, ?), began + ?) - began';
        $all = [];
        foreach (DB::table('automation_sleeps')->where('began', '>', $now - self::DAYS * 86400)->groupBy('rest_id', 'real')
            ->selectRaw("rest_id, `real`, count(*) as stops, count(distinct server_id) as servers, sum($seconds) as seconds, sum(($seconds) * (memory / 1073741824)) as gb", [$now, self::LONGEST, $now, self::LONGEST])->get() as $one) {
            $all[$one->rest_id][$one->real ? 'did' : 'would'] = ['stops' => (int) $one->stops, 'servers' => (int) $one->servers, 'hours' => round($one->seconds / 3600, 1), 'memory' => round($one->gb / 3600, 1)];
        }
        $none = ['stops' => 0, 'servers' => 0, 'hours' => 0.0, 'memory' => 0.0];

        return array_map(fn (array $one): array => ($one['did'] ?? $none) + ['would' => $one['would'] ?? $none], $all);
    }

    /**
     * What a person of this server has to know. Null: no such rule has to do with it.
     *
     * @return array{at: int|null, stay: int|null, by: string|null, may: bool, days: int, name: string}|null
     */
    public static function said(User $user, Server $server): ?array
    {
        $quiet = Quiet::query()->find($server->id);
        $rest = $quiet?->rest_id === null ? null : Rest::query()->find($quiet->rest_id);
        if ($rest === null || $rest->mode !== 'stop') {
            return null;
        }

        return ['at' => $quiet->warned === null ? null : $quiet->warned + $rest->warn * 60, 'stay' => $quiet->stay !== null && $quiet->stay > time() ? $quiet->stay : null, 'by' => $quiet->stay_by,
            'may' => $rest->stay > 0 && $user->can('control.start', $server), 'days' => $rest->stay, 'minutes' => $rest->minutes, 'name' => $rest->name];
    }

    public static function tidy(): void
    {
        Sleep::query()->where('began', '<', time() - 2 * self::DAYS * 86400)->delete();
        Quiet::query()->where('seen', '<', time() - 7 * 86400)->where(fn ($query) => $query->whereNull('stay')->orWhere('stay', '<', time()))->delete();
    }
}
