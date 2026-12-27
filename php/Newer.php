<?php

declare(strict_types=1);

namespace Automation;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Contracts\Files\ReadsFileContents;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Throwable;

/**
 * Has the game or the software of a server an update? Games of Steam: the build that lies on the server against the newest one of the same branch.
 * Minecraft: what the extension Versions knows.
 */
final class Newer
{
    /** Minutes between two looks at the same server. */
    private const int EVERY = 15;

    /** Seconds an answer from Steam's list is good for, and how long a failure is remembered. */
    private const int FRESH = 900;

    private const int FAILED = 300;

    private const string STEAM = 'https://api.steamcmd.net/v1/info/';

    /** Variables in which eggs keep the number of the game at Steam. */
    private const array NUMBERS = ['SRCDS_APPID', 'STEAM_APPID', 'STEAM_APP_ID', 'APP_ID', 'APPID'];

    public static function waits(): bool
    {
        return rescue(fn (): bool => Rule::query()->live(['update'])->exists(), false, false);
    }

    /** Which way there is to know: "none" means that a rule cannot wait for updates here. @return 'steam'|'minecraft'|'none' */
    public static function way(Server $server): string
    {
        return match (true) {
            self::number($server) !== null => 'steam',
            Versioned::there() === 'yes' && in_array('eula', (array) $server->egg->inherit_features, true) => 'minecraft',
            default => 'none',
        };
    }

    /** Every server with such a rule, the longest not looked at first. One not reached in this time is first the next time. */
    public static function look(float $until): void
    {
        $rules = Rule::query()->live(['update'])->get()->groupBy('server_id');
        $known = Watched::query()->whereIn('server_id', $rules->keys())->get()->keyBy('server_id');
        $due = $rules->keys()->filter(fn (int $id): bool => $known->get($id)?->newer_at?->gt(now()->subMinutes(self::EVERY)->addSeconds(30)) !== true)
            ->sortBy(fn (int $id): int => $known->get($id)?->newer_at?->getTimestamp() ?? 0);
        $asked = $there = [];
        foreach ($due->chunk(100) as $some) {
            $servers = Server::query()->with(['node', 'egg', 'allocation'])->whereIn('id', $some)->get()->keyBy('id');
            // Each node is asked once, briefly. The servers of one that is silent are left out this time, so that they hold up no others.
            $new = $servers->pluck('node')->filter()->keyBy('id')->diffKeys($asked);
            $asked += $new->all();
            $there += $new->isEmpty() ? [] : Node::all($new->values());
            foreach ($some as $id) {
                if (microtime(true) > $until) {
                    return;
                }
                $server = $servers->get($id);
                if ($server === null || $server->status !== null || $server->transfer !== null || ! isset($there[$server->uuid]) || ! Allowed::open($server)) {
                    continue;
                }
                $seen = [];
                foreach ($rules->get($id)->groupBy(fn (Rule $rule): string => $rule->starts['of']) as $of => $waiting) {
                    $seen[$of] = $found = self::asked($server, (string) $of);
                    foreach ($found['old'] ?? false ? $waiting : [] as $rule) {
                        rescue(fn () => self::tell($rule, $found));
                    }
                }
                // The program of a Minecraft server is read by the queue first: the answer is there in a moment, so the next look comes soon, but only once.
                $reading = in_array('reading', array_column($seen, 'why'), true) && ! in_array('reading', array_column($known->get($id)?->newer ?? [], 'why'), true);
                Watched::query()->updateOrCreate(['server_id' => $id], ['newer_at' => $reading ? now()->subMinutes(self::EVERY - 2) : now(), 'newer' => $seen]);
            }
        }
    }

    /**
     * Once for each version. A rule whose conditions are not met hears of it again at the next look, so "only at night" means: tonight.
     *
     * @param array<string, mixed> $found
     */
    private static function tell(Rule $rule, array $found): void
    {
        if (($rule->memory['version'] ?? null) === $found['mark']) {
            return;
        }
        $run = Begin::rule($rule, ['type' => 'update', 'version' => $found['said'], 'before' => $found['now']], 'u:'.substr(hash('sha256', $found['mark']), 0, 20).':'.intdiv(time(), 60));
        if ($run !== null) {
            Rule::query()->whereKey($rule->id)->toBase()->update(['memory' => json_encode((object) (['version' => $found['mark']] + $rule->memory))]);
        }
    }

    /** What is there and what is newest. "why" says why nobody knows. @return array<string, mixed> */
    public static function asked(Server $server, string $of): array
    {
        try {
            $found = self::of($server, $of);

            return $found === null ? ['why' => 'reading'] : array_intersect_key($found, array_flip(['old', 'now', 'said', 'mark']));
        } catch (Refused $problem) {
            return ['why' => $problem->getMessage()];
        }
    }

    /**
     * @return array{old: bool, now: string, said: string, mark: string}|null null: the program is being read, ask again in a moment
     *
     * @throws Refused
     */
    public static function of(Server $server, string $of): ?array
    {
        $number = self::number($server);

        return $number === null ? self::minecraft($server, $of) : self::steam($server, $number);
    }

    /** @return array{old: bool, now: string, said: string, mark: string} */
    private static function steam(Server $server, int $number): array
    {
        try {
            $text = Paths::find($server, "steamapps/appmanifest_$number.acf") === null ? '' : app(ReadsFileContents::class)->read($server, "/steamapps/appmanifest_$number.acf", 200_000);
        } catch (DaemonConnectionException) {
            throw new Refused('node');
        }
        [$build, $branch] = self::installed($text);
        throw_if($build === null, new Refused('no_version'));
        $newest = self::public($number)[$branch] ?? throw new Refused('source');

        // Only a higher number: Steam's list can lag behind, and going back is nobody's update.
        return ['old' => (int) $newest > (int) $build, 'now' => $build, 'said' => $newest, 'mark' => $newest];
    }

    /** @return array{string|null, string} the build and the branch it is of */
    public static function installed(string $text): array
    {
        $build = preg_match('/"buildid"\s+"(\d{1,18})"/', $text, $one) === 1 ? $one[1] : null;
        $branch = preg_match('/"BetaKey"\s+"([\w.\- ]{1,60})"/i', $text, $one) === 1 ? strtolower($one[1]) : 'public';

        return [$build, $branch];
    }

    /** The newest build of each open branch. Many servers of one game are one question. @return array<string, string> */
    private static function public(int $number): array
    {
        $key = "automation:steam:$number";
        $known = Cache::get($key);
        if (! is_array($known)) {
            $known = Cache::lock("$key:asks", 30)->get(function () use ($number, $key): array {
                $known = [];
                try {
                    $known = self::branches((array) Outside::to(self::STEAM.$number, 10)->acceptJson()->get(self::STEAM.$number)->throw()->json(), $number);
                } catch (Throwable) {
                    // Nobody knows just now.
                }
                Cache::put($key, $known, $known === [] ? self::FAILED : self::FRESH);

                return $known;
            });
        }

        return is_array($known) ? $known : [];
    }

    /** @param array<string, mixed> $said @return array<string, string> */
    public static function branches(array $said, int $number): array
    {
        $all = [];
        foreach ((array) ($said['data'][$number]['depots']['branches'] ?? []) as $name => $one) {
            $build = is_array($one) ? ($one['buildid'] ?? null) : null;
            if (is_scalar($build) && preg_match('/^\d{1,18}$/D', (string) $build) === 1) {
                $all[strtolower((string) $name)] = (string) $build;
            }
        }

        return $all;
    }

    /** The number of the game at Steam, from the variables of the egg or from what its installer fetches. */
    public static function number(Server $server): ?int
    {
        foreach ($server->resolvedVariables() as $one) {
            if (in_array($one->env_variable, self::NUMBERS, true) && preg_match('/^[1-9]\d{1,8}$/D', trim((string) $one->server_value)) === 1) {
                return (int) trim((string) $one->server_value);
            }
        }

        return self::fetched((string) $server->egg->script_install);
    }

    public static function fetched(string $script): ?int
    {
        return preg_match('/(?:\bapp_update\s+"?|^\s*(?:export\s+)?(?:SRCDS_|STEAM_)?APP_?ID="?)([1-9]\d{1,8})\b/m', $script, $one) === 1 ? (int) $one[1] : null;
    }

    /**
     * @param 'build'|'version' $of build: a newer build of the same game version; version: a newer version of the game
     * @return array{old: bool, now: string, said: string, mark: string, software: string, version: string, build: string|null, whole: bool}|null
     *
     * @throws Refused
     */
    public static function minecraft(Server $server, string $of): ?array
    {
        throw_unless(Versioned::there() === 'yes', new Refused('no_versions'));
        try {
            $now = app(\Versions\Running::class)->known($server);
            if ($now === null) {
                return null;
            }
            throw_if($now['state'] !== 'known' || $now['software'] === null || $now['version'] === null, new Refused('no_version'));
            $sources = app(\Versions\Sources::class);
            $all = ['now' => trim("{$now['name']} {$now['version']}".($now['build'] === null || $now['build'] === $now['version'] ? '' : " ({$now['build']})")), 'software' => $now['software']];
            if ($of === 'version') {
                $newest = $sources->suggest($now['software']);
                throw_if($newest === null, new Refused('source'));

                return $all + ['old' => $sources->compare($now['version'], $newest) === -1, 'said' => "{$now['name']} $newest", 'mark' => $newest, 'version' => $newest, 'build' => null, 'whole' => true];
            }
            throw_if($now['build'] === null, new Refused('no_version'));
            $newest = $sources->fitting($now['software'], $now['version'], null);
            $places = array_flip(array_column($sources->builds($now['software'], $now['version']), 'id'));
            // The list has the newest first. A build it does not name any more is compared by its number.
            $old = $newest !== $now['build'] && (isset($places[$newest], $places[$now['build']]) ? $places[$newest] < $places[$now['build']] : version_compare($now['build'], $newest, '<'));

            return $all + ['old' => $old, 'said' => "{$now['name']} {$now['version']} ($newest)", 'mark' => "{$now['version']}/$newest", 'version' => $now['version'], 'build' => $newest, 'whole' => false];
        } catch (\Versions\Refused) {
            throw new Refused('no_version');
        } catch (DaemonConnectionException) {
            throw new Refused('node');
        } catch (\Versions\SourceDown) {
            throw new Refused('source');
        }
    }

    /**
     * Puts it there. A newer game changes the world for good, so a copy of it is kept then; another build of the same game does not.
     *
     * @param array{software: string, version: string, build: string|null, whole: bool} $newer
     */
    public static function begin(Server $server, User $user, array $newer): int
    {
        try {
            return \Versions\Versions::begin($server, $user, ['software' => $newer['software'], 'version' => $newer['version'], 'build' => $newer['build'], 'world' => $newer['whole'] ? 'along' : 'as_is'], 'automation');
        } catch (\Versions\Refused) {
            throw new Refused('upgrade_stop');
        } catch (\Versions\SourceDown) {
            throw new Refused('upgrade');
        }
    }
}
