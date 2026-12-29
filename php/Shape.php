<?php

declare(strict_types=1);

namespace Automation;

use Cron\CronExpression;
use DateTimeZone;
use Pterodactyl\Models\Server;
use Throwable;
use Pterodactyl\Services\Extensions\ExtensionRepository;

/**
 * What a rule may look like. Everything that comes in goes through here and comes out with exactly the fields that are known.
 *
 * starts: {type: time, at: see Times} | on | off | crash | hand | {cpu|memory|disk, over: percent, minutes} | {console, text, ignore_chat} | {empty, minutes} | {backup, result: done|failed}
 *         | {update, of: build|version, tell} | {idle, minutes, cpu, net}
 * only:   {state: on|off, hours: {from, to}, days: 0-6, zone, limit: {times, minutes, tell}}, each only when wanted
 * steps:  {type, go_on, …}: command text | message text with | start | stop, restart ahead text with | backup room | files folder pattern days keep
 *         | web method url body (since 1.2 also form headers) | mail to: me|owner, text | wait seconds | rule rule
 *         | write path how text | copy, move from to there | upgrade to: build|version; "again" {times, seconds} where a step may be repeated
 */
final class Shape
{
    public const array KINDS = ['time', 'on', 'off', 'crash', 'cpu', 'memory', 'disk', 'console', 'empty', 'backup', 'hand', 'players', 'offline', 'installed', 'update', 'idle'];

    /** What 1.0.3 does not know. A rule with any of it is kept apart (Rule::pack). */
    private const array NEW_KINDS = ['players', 'offline', 'installed'];

    private const array NEW_STEPS = ['branch', 'await'];

    /** What 1.1 does not know either: starts, conditions and steps. */
    private const array NEWEST_KINDS = ['update', 'idle'];

    private const array NEWEST_CONDITIONS = ['file', 'backups', 'before'];

    private const array NEWEST_STEPS = ['write', 'copy', 'move', 'upgrade'];

    /**
     * Steps that may be tried again after they failed, because doing them twice comes to the same as doing them once. Not among them: a command and
     * a message (said twice), a restart (throws the players out twice), an email, a rule, a wait, what is added to a file, and data that is sent
     * with POST or PATCH, where the other side may act twice.
     */
    private const array REPEATS = ['start', 'stop', 'backup', 'files', 'copy', 'move', 'upgrade'];

    public const array MEASURES = ['cpu', 'memory', 'disk'];

    public const int STEPS = 50;

    /** Folders of a server in which other extensions keep their things. They have a page and rights of their own, so no rule gets at them by the path. */
    private const array CLOSED = ['.appsx', '.arktools', '.backups-plus', '.cfxtools', '.factorio', '.cs2', '.dontstarve', '.gmod-panel', '.sevendays', '.valheim', '.hytale-bloxent', '.files-uploads', '.games', '.market', '.network', '.rusttools', '.palworld', '.saves', '.templates', '.terraria', '.trash', '.versions', '.worlds', '.zomboidtools'];

    /** Programs have folders of these names themselves, so an extension of such a name closes nothing by it. */
    private const array PROGRAMS = ['cache', 'config', 'local', 'node', 'steam'];

    /** The list, and by the same rule the folder of every installed extension: ".<its id>". One added later is respected as well. @return list<string> */
    private static function folders(): array
    {
        try {
            $installed = app(ExtensionRepository::class)->discovered()->keys()->all();
        } catch (Throwable) {
            $installed = [];
        }

        return [...self::CLOSED, ...array_map(fn (string $id): string => ".$id", array_values(array_diff(array_map(strval(...), $installed), self::PROGRAMS)))];
    }

    /** What a person needs to have on the server for a step, by the names of the panel. */
    private const array RIGHTS = [
        'command' => ['control.console'], 'message' => ['control.console'], 'start' => ['control.start'], 'stop' => ['control.stop'], 'restart' => ['control.restart'],
        'backup' => ['backup.create'], 'files' => ['file.read', 'file.delete'], 'web' => [], 'mail' => [], 'wait' => [], 'rule' => [],
        // "if" and "jump" are how a branch lies in a run.
        'branch' => [], 'await' => [], 'if' => [], 'jump' => [],
        'write' => ['file.read', 'file.create', 'file.update'], 'copy' => ['file.read', 'file.create', 'file.update'], 'move' => ['file.read', 'file.update'],
        'upgrade' => ['ext.versions.change'],
    ];

    /** @param array<array-key, mixed> $in @return array<string, mixed> */
    public static function starts(array $in): array
    {
        $type = $in['type'] ?? null;
        self::must(in_array($type, self::KINDS, true), 'when');
        self::must($type !== 'console' || Limits::console(), 'console_off');

        return ['type' => $type] + match (true) {
            $type === 'time' => ['at' => self::at(is_array($in['at'] ?? null) ? $in['at'] : [])],
            in_array($type, self::MEASURES, true) => ['over' => self::number($in['over'] ?? null, 1, $type === 'cpu' ? 1000 : 100, 'over'), 'minutes' => self::number($in['minutes'] ?? null, 1, 240, 'minutes')],
            $type === 'console' => ['text' => self::text($in['text'] ?? null, 3, 120, 'text'), 'ignore_chat' => ($in['ignore_chat'] ?? true) !== false],
            $type === 'empty' => ['minutes' => self::number($in['minutes'] ?? null, 5, 1440, 'minutes')],
            $type === 'backup' => ['result' => self::one($in['result'] ?? null, ['done', 'failed'], 'when')],
            $type === 'players' => ['at_least' => self::number($in['at_least'] ?? null, 1, 500, 'count')],
            $type === 'offline' => ['minutes' => self::number($in['minutes'] ?? null, 2, 1440, 'minutes')],
            $type === 'update' => ['of' => self::one($in['of'] ?? 'build', ['build', 'version'], 'when'), 'tell' => ($in['tell'] ?? false) === true],
            $type === 'idle' => ['minutes' => self::number($in['minutes'] ?? null, 10, 1440, 'minutes'), 'cpu' => self::number($in['cpu'] ?? null, 1, 1000, 'over'), 'net' => self::number($in['net'] ?? null, 1, 10_000, 'net')],
            default => [],
        };
    }

    /** @param array<array-key, mixed> $in @return array<string, mixed> */
    public static function at(array $in): array
    {
        $kind = self::one($in['kind'] ?? null, ['daily', 'weekly', 'monthly', 'minutes', 'hours', 'cron'], 'time');
        $at = ['kind' => $kind, 'zone' => self::zone($in['zone'] ?? null)];
        if ($kind === 'minutes') {
            $at['every'] = self::one($in['every'] ?? null, [5, 10, 15, 20, 30], 'time');
        } elseif ($kind === 'hours') {
            $at += ['every' => self::one($in['every'] ?? null, [1, 2, 3, 4, 6, 8, 12], 'time'), 'minute' => self::number($in['minute'] ?? 0, 0, 59, 'time')];
        } elseif ($kind === 'cron') {
            $cron = is_string($in['cron'] ?? null) ? trim($in['cron']) : '';
            self::must(strlen($cron) <= 100 && count(preg_split('/\s+/', $cron) ?: []) === 5 && CronExpression::isValidExpression($cron), 'time');
            $at['cron'] = $cron;
        } else {
            $times = array_values(array_unique(is_array($in['times'] ?? null) ? $in['times'] : [], SORT_REGULAR));
            self::must($times !== [] && count($times) <= 12 && array_all($times, fn (mixed $time): bool => is_string($time) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $time) === 1), 'time');
            sort($times);
            $at['times'] = $times;
            if ($kind === 'weekly') {
                $at['days'] = self::days($in['days'] ?? null);
            } elseif ($kind === 'monthly') {
                $at['day'] = self::number($in['day'] ?? null, 0, 31, 'time');
            }
        }
        try {
            self::must(Times::pause($at, now()->toImmutable()) >= Limits::shortest(), 'too_often', ['minutes' => Limits::shortest()]);
        } catch (\RuntimeException $problem) {
            throw $problem instanceof Refused ? $problem : new Refused('never');
        }

        return $at;
    }

    /**
     * Either the three conditions of 1.0.3, all of which must hold ({state, hours, days, zone}), or a list with "all" or "any" ({match, check}).
     * A list that says no more than the old three is written down as them, so that such a rule stays one that 1.0.3 runs the same way.
     *
     * @param array<array-key, mixed> $in @return array<string, mixed>
     */
    public static function only(array $in): array
    {
        $only = [];
        if (is_array($in['check'] ?? null) && $in['check'] !== []) {
            $match = self::one($in['match'] ?? 'all', ['all', 'any'], 'only');
            $check = self::conditions($in['check']);
            // Before the first step there is no step before.
            self::must(! in_array('before', array_column($check, 'type'), true), 'before_first');
            $plain = self::plain($check, $match);
            if ($plain === null) {
                $only = ['match' => $match, 'check' => $check];
            } else {
                $only = $plain;
            }
        } else {
            if (($in['state'] ?? null) !== null) {
                $only['state'] = self::one($in['state'], ['on', 'off'], 'only');
            }
            if (is_array($in['hours'] ?? null)) {
                $only['hours'] = self::between($in['hours']);
            }
            if (is_array($in['days'] ?? null)) {
                $only['days'] = self::days($in['days']);
            }
            if (isset($only['hours']) || isset($only['days'])) {
                $only['zone'] = self::zone($in['zone'] ?? null);
            }
        }
        if (is_array($in['limit'] ?? null)) {
            $only['limit'] = ['times' => self::number($in['limit']['times'] ?? null, 1, 50, 'limit'), 'minutes' => self::number($in['limit']['minutes'] ?? null, 1, 10080, 'limit'), 'tell' => ($in['limit']['tell'] ?? false) === true];
        }

        return $only;
    }

    /** @param array<array-key, mixed> $in @return array{from: string, to: string} */
    private static function between(array $in): array
    {
        $hours = [];
        foreach (['from', 'to'] as $end) {
            $time = $in[$end] ?? null;
            self::must(is_string($time) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $time) === 1, 'hours');
            $hours[$end] = $time;
        }
        self::must($hours['from'] !== $hours['to'], 'hours');

        return $hours;
    }

    /** @param array<array-key, mixed> $in @return list<array<string, mixed>> */
    public static function conditions(array $in): array
    {
        self::must($in !== [] && count($in) <= Cond::MOST && array_is_list($in), 'conditions', ['least' => 1, 'most' => Cond::MOST]);

        return array_map(function (mixed $one): array {
            $one = is_array($one) ? $one : [];
            $type = self::one($one['type'] ?? null, ['state', 'hours', 'days', 'players', 'cpu', 'memory', 'disk', 'uptime', 'backup', 'file', 'backups', 'before'], 'only');

            return ['type' => $type] + match ($type) {
                'state' => ['is' => self::one($one['is'] ?? null, ['on', 'off'], 'only')],
                'hours' => self::between($one) + ['zone' => self::zone($one['zone'] ?? null)],
                'days' => ['days' => self::days($one['days'] ?? null), 'zone' => self::zone($one['zone'] ?? null)],
                'players' => ($is = self::one($one['is'] ?? null, ['none', 'atleast'], 'only')) === 'none' ? ['is' => $is] : ['is' => $is, 'count' => self::number($one['count'] ?? null, 1, 500, 'count')],
                'uptime' => ['is' => self::one($one['is'] ?? null, ['over', 'under'], 'only'), 'minutes' => self::number($one['minutes'] ?? null, 1, 10080, 'minutes')],
                'backup' => ['hours' => self::number($one['hours'] ?? null, 1, 720, 'backup_hours')],
                'backups' => ['is' => self::one($one['is'] ?? null, ['atleast', 'fewer'], 'only'), 'count' => self::number($one['count'] ?? null, 1, 1000, 'backups')],
                'before' => ['is' => self::one($one['is'] ?? null, ['worked', 'failed', 'skipped'], 'only')],
                'file' => ['path' => self::path($one['path'] ?? null), 'is' => $is = self::one($one['is'] ?? null, ['there', 'missing', 'over', 'under'], 'only')]
                    + (in_array($is, ['over', 'under'], true) ? ['mb' => self::number($one['mb'] ?? null, 1, 1_000_000, 'mb')] : []),
                default => ['is' => self::one($one['is'] ?? null, ['over', 'under'], 'only'), 'percent' => self::number($one['percent'] ?? null, 1, $type === 'cpu' ? 1000 : 100, 'over')],
            };
        }, $in);
    }

    /** The old form of a list of conditions, when it has one. @param list<array<string, mixed>> $check @return array<string, mixed>|null */
    private static function plain(array $check, string $match): ?array
    {
        $types = array_column($check, 'type');
        if ($match !== 'all' && count($check) > 1 || array_diff($types, ['state', 'hours', 'days']) !== [] || count($types) !== count(array_unique($types))) {
            return null;
        }
        $only = [];
        $zones = [];
        foreach ($check as $one) {
            if ($one['type'] === 'state') {
                $only['state'] = $one['is'];
            } else {
                $only[$one['type']] = $one['type'] === 'hours' ? ['from' => $one['from'], 'to' => $one['to']] : $one['days'];
                $zones[] = $one['zone'];
            }
        }
        if (count(array_unique($zones)) > 1) {
            return null;
        }

        return $only + ($zones === [] ? [] : ['zone' => $zones[0]]);
    }

    /**
     * Which version understands a rule: 0 all of them, 1 only 1.1 and later, 2 only 1.2 and later.
     *
     * @param array<string, mixed> $starts @param array<string, mixed> $only @param list<array<string, mixed>> $steps
     */
    public static function level(array $starts, array $only, array $steps): int
    {
        $all = self::every($steps);
        $asked = array_column(array_merge($only['check'] ?? [], ...array_map(fn (array $step): array => $step['if'] ?? [], $all)), 'type');
        $type = $starts['type'] ?? null;
        if (in_array($type, self::NEWEST_KINDS, true) || array_intersect($asked, self::NEWEST_CONDITIONS) !== []
            || array_any($all, fn (array $step): bool => in_array($step['type'], self::NEWEST_STEPS, true) || isset($step['again']) || isset($step['form']) || isset($step['headers']))) {
            return 2;
        }

        return (int) (in_array($type, self::NEW_KINDS, true) || isset($only['check']) || array_any($all, fn (array $step): bool => in_array($step['type'], self::NEW_STEPS, true)));
    }

    /** Every step, those inside a branch as well. @param list<array<string, mixed>> $steps @return list<array<string, mixed>> */
    public static function every(array $steps): array
    {
        $all = [];
        foreach ($steps as $step) {
            $all[] = $step;
            if ($step['type'] === 'branch') {
                array_push($all, ...$step['then'], ...$step['else']);
            }
        }

        return $all;
    }

    /** The same steps with something done to each, inside branches too. @param list<array<string, mixed>> $steps @return list<array<string, mixed>> */
    public static function each(array $steps, callable $do): array
    {
        return array_map(function (array $step) use ($do): array {
            if ($step['type'] === 'branch') {
                $step['then'] = self::each($step['then'], $do);
                $step['else'] = self::each($step['else'], $do);
            }

            return $do($step);
        }, $steps);
    }

    /**
     * A run holds one list: "if" says where "otherwise" begins and where the branch ends, "jump" steps over the other side.
     *
     * @param list<array<string, mixed>> $steps @return list<array<string, mixed>>
     */
    public static function flat(array $steps): array
    {
        $flat = [];
        foreach ($steps as $step) {
            if ($step['type'] !== 'branch') {
                $flat[] = $step;

                continue;
            }
            $other = count($flat) + 1 + count($step['then']) + ($step['else'] === [] ? 0 : 1);
            $end = $other + count($step['else']);
            array_push($flat, ['type' => 'if', 'go_on' => false, 'match' => $step['match'], 'if' => $step['if'], 'other' => $other, 'end' => $end], ...$step['then']);
            if ($step['else'] !== []) {
                array_push($flat, ['type' => 'jump', 'go_on' => false, 'to' => $end], ...$step['else']);
            }
        }

        return $flat;
    }

    /**
     * Up to STEPS in all, those in a branch counted; a branch does not hold another.
     *
     * @param array<array-key, mixed> $in @return list<array<string, mixed>>
     */
    public static function steps(array $in): array
    {
        self::must($in !== [] && count($in) <= self::STEPS && array_is_list($in), 'steps', ['least' => 1, 'most' => self::STEPS]);
        $steps = [];
        foreach ($in as $place => $step) {
            try {
                $step = is_array($step) ? $step : [];
                $steps[] = ($step['type'] ?? null) === 'branch' ? self::branch($step) : self::step($step);
            } catch (Refused $problem) {
                throw new Refused($problem->getMessage(), $problem->status, ['step' => $place] + $problem->about);
            }
        }
        self::must(count(self::every($steps)) <= self::STEPS, 'steps', ['least' => 1, 'most' => self::STEPS]);
        // "The step before" needs one. A branch is not one itself: what counts is what was done last.
        if (in_array('before', array_column($steps[0]['if'] ?? [], 'type'), true)) {
            throw new Refused('before_first', about: ['step' => 0]);
        }
        foreach (($steps[0]['type'] === 'branch') ? [$steps[0]['then'][0], $steps[0]['else'][0] ?? []] : [] as $first) {
            self::must(! in_array('before', array_column($first['if'] ?? [], 'type'), true), 'before_first', ['step' => 0]);
        }

        return $steps;
    }

    /** @param array<array-key, mixed> $in @return array<string, mixed> */
    private static function branch(array $in): array
    {
        $sides = [];
        foreach (['then', 'else'] as $side) {
            $all = $in[$side] ?? [];
            self::must(is_array($all) && array_is_list($all) && count($all) <= self::STEPS && ($side === 'else' || $all !== []), 'branch_empty');
            $sides[$side] = array_map(function (mixed $step): array {
                self::must(($step['type'] ?? null) !== 'branch', 'branch_deep');

                return self::step(is_array($step) ? $step : []);
            }, $all);
        }

        return ['type' => 'branch', 'go_on' => false, 'match' => self::one($in['match'] ?? 'all', ['all', 'any'], 'only'), 'if' => self::conditions(is_array($in['if'] ?? null) ? $in['if'] : [])] + $sides;
    }

    /**
     * The panel takes spaces and empty lines off the ends of every word that is sent. For what goes into a file or to a service they count, so those two
     * are read once more from the request as it came.
     */
    public static function whole(mixed $trimmed, mixed $sent): mixed
    {
        if (! is_array($trimmed) || ! is_array($sent)) {
            return $trimmed;
        }
        $exact = ['write' => 'text', 'web' => 'body'][is_string($trimmed['type'] ?? null) ? $trimmed['type'] : ''] ?? null;
        foreach ($trimmed as $key => $one) {
            $trimmed[$key] = $key === $exact && is_string($sent[$key] ?? null) ? $sent[$key] : self::whole($one, $sent[$key] ?? null);
        }

        return $trimmed;
    }

    /** @param array<array-key, mixed> $in @return array<string, mixed> */
    public static function step(array $in): array
    {
        $type = $in['type'] ?? null;
        self::must(is_string($type) && isset(self::RIGHTS[$type]) && ! in_array($type, ['branch', 'if', 'jump'], true), 'step');
        self::must(Limits::allows($type), 'action');
        $say = fn (): array => ['text' => self::text($in['text'] ?? null, 1, 300, 'text'), 'with' => self::with($in['with'] ?? null)];

        $step = ['type' => $type, 'go_on' => ($in['go_on'] ?? false) === true] + match ($type) {
            'command' => ['text' => self::text($in['text'] ?? null, 1, 500, 'text')],
            'message' => $say(),
            'stop', 'restart' => ['ahead' => $ahead = self::one($in['ahead'] ?? 0, [0, 1, 5, 10, 15, 30], 'ahead')] + ($ahead > 0 ? $say() : []),
            'backup' => ['room' => ($in['room'] ?? false) === true],
            'files' => self::files($in),
            'web' => self::web($in),
            'mail' => ['to' => self::one($in['to'] ?? 'me', ['me', 'owner'], 'to'), 'text' => self::text($in['text'] ?? null, 1, 1000, 'text', true)],
            'wait' => ['seconds' => self::number($in['seconds'] ?? null, 5, 7200, 'wait')],
            'await' => ['match' => self::one($in['match'] ?? 'all', ['all', 'any'], 'only'), 'if' => self::conditions(is_array($in['if'] ?? null) ? $in['if'] : []), 'minutes' => self::number($in['minutes'] ?? null, 1, 240, 'minutes')],
            'rule' => ['rule' => self::number($in['rule'] ?? null, 1, PHP_INT_MAX, 'rule')],
            'write' => ['path' => self::path($in['path'] ?? null), 'how' => self::one($in['how'] ?? 'new', ['new', 'add'], 'how'), 'text' => self::content($in['text'] ?? null)],
            'copy', 'move' => self::way($in),
            'upgrade' => ['to' => self::one($in['to'] ?? 'build', ['build', 'version'], 'step')],
            default => [],
        };
        $again = $in['again'] ?? null;
        if (is_array($again)) {
            self::must(self::repeats($step), 'again');
            $step['again'] = ['times' => self::number($again['times'] ?? null, 1, 5, 'again'), 'seconds' => self::one($again['seconds'] ?? null, [30, 60, 300, 900], 'again')];
        }

        return $step;
    }

    /** Whether doing this step twice comes to the same as doing it once. @param array<string, mixed> $step */
    public static function repeats(array $step): bool
    {
        return in_array($step['type'], self::REPEATS, true)
            || $step['type'] === 'write' && $step['how'] === 'new'
            || $step['type'] === 'web' && in_array($step['method'], ['GET', 'PUT', 'DELETE'], true);
    }

    /** @param list<array<string, mixed>> $steps @return list<string> */
    public static function rights(array $steps): array
    {
        $rights = [];
        foreach (self::every($steps) as $step) {
            array_push($rights, ...self::RIGHTS[$step['type']], ...Cond::rights($step['if'] ?? []));
            if ($step['type'] === 'backup' && $step['room']) {
                $rights[] = 'backup.delete';
            }
            if (($step['ahead'] ?? 0) > 0) {
                $rights[] = 'control.console';
            }
            if (($step['there'] ?? '') === 'replace') {
                $rights[] = 'file.delete';
            }
        }

        return array_values(array_unique($rights));
    }

    /** Who may not see something may not have a rule wait for it either. @param array<string, mixed> $starts @return list<string> */
    public static function sees(array $starts): array
    {
        return match ($starts['type']) {
            'console' => ['websocket.connect'],
            'backup' => ['backup.read'],
            default => [],
        };
    }

    /** @param list<array<string, mixed>> $steps */
    public static function powers(array $steps): bool
    {
        return array_any(self::every($steps), fn (array $step): bool => in_array($step['type'], ['start', 'stop', 'restart', 'upgrade'], true));
    }

    /** Rules that run rules never come back to where they began. @param list<array<string, mixed>> $steps */
    public static function chain(Server $server, ?int $id, array $steps): void
    {
        $all = Rule::query()->where('server_id', $server->id)->get()->keyBy('id');
        $look = function (array $steps, array $above) use (&$look, $all, $id): void {
            foreach (self::every($steps) as $step) {
                if ($step['type'] !== 'rule') {
                    continue;
                }
                $next = $all->get($step['rule']);
                throw_if($next === null, new Refused('rule'));
                throw_if($next->id === $id || in_array($next->id, $above, true), new Refused('circle'));
                throw_if(count($above) >= Begin::DEPTH, new Refused('deep'));
                $look($next->steps, [...$above, $next->id]);
            }
        };
        $look($steps, []);
    }

    /** Seen the way the node joins a path. Its disk tells capitals apart, so ".Trash" is a folder like any other. */
    public static function closed(string $folder): bool
    {
        $path = [];
        foreach (explode('/', str_replace('\\', '/', $folder)) as $part) {
            if ($part === '..') {
                array_pop($path);
            } elseif ($part !== '' && $part !== '.') {
                $path[] = $part;
            }
        }

        return in_array($path[0] ?? '', self::folders(), true);
    }

    /** A file or folder of the server, written without a slash in front. Not one of those that belong to other extensions. */
    private static function path(mixed $in): string
    {
        $path = is_string($in) ? trim(str_replace('\\', '/', $in), ' /') : '';
        $parts = explode('/', $path);
        self::must($path !== '' && strlen($path) <= 400 && mb_check_encoding($path, 'UTF-8') && preg_match('/[\x00-\x1f\x7f]/', $path) !== 1
            && array_all($parts, fn (string $part): bool => trim($part) !== '' && $part !== '.' && $part !== '..' && strlen($part) <= 200), 'path');
        self::must(! self::closed($path), 'closed');

        return $path;
    }

    /** What stands in a file: lines and tabs, and nothing a program would stumble over. */
    private static function content(mixed $in): string
    {
        $text = is_string($in) ? str_replace("\r\n", "\n", $in) : '';
        self::must(mb_check_encoding($text, 'UTF-8') && mb_strlen($text) <= 10_000 && preg_match('/[\x00-\x08\x0b-\x1f\x7f]/', $text) !== 1, 'content');

        return $text;
    }

    /** From here to there, for a copy, a move and a new name. @param array<array-key, mixed> $in @return array<string, mixed> */
    private static function way(array $in): array
    {
        $from = self::path($in['from'] ?? null);
        $to = self::path($in['to'] ?? null);
        self::must($from !== $to, 'same');
        self::must(! str_starts_with("$to/", "$from/"), 'inside');

        return ['from' => $from, 'to' => $to, 'there' => self::one($in['there'] ?? 'stop', ['stop', 'replace'], 'how')];
    }

    public static function name(mixed $in): string
    {
        $name = is_string($in) ? trim((string) preg_replace('/[\x00-\x1f\x7f]+/', ' ', $in)) : '';
        self::must($name !== '' && mb_strlen($name) <= 80, 'name');

        return $name;
    }

    /** @param array<array-key, mixed> $in name, when, only, steps @return array{name: string, starts: array<string, mixed>, only: array<string, mixed>, steps: list<array<string, mixed>>} */
    public static function rule(array $in): array
    {
        $rule = ['name' => self::name($in['name'] ?? null), 'starts' => self::starts((array) ($in['when'] ?? [])), 'only' => self::only((array) ($in['only'] ?? [])), 'steps' => self::steps((array) ($in['steps'] ?? []))];
        if ($rule['starts']['tell'] ?? false) {
            // "Only tell me" is a promise that nothing happens to the server.
            foreach ($rule['steps'] as $place => $step) {
                self::must($step['type'] === 'mail', 'only_tell', ['step' => $place]);
            }
        }

        return $rule;
    }

    public static function host(string $url): string
    {
        return (string) (parse_url($url, PHP_URL_HOST) ?: '');
    }

    /** @param array<array-key, mixed> $in @return array<string, mixed> */
    private static function files(array $in): array
    {
        $folder = is_string($in['folder'] ?? null) ? trim(str_replace('\\', '/', $in['folder']), " /") : '';
        self::must(strlen($folder) <= 200 && preg_match('/[\x00-\x1f]/', $folder) !== 1 && ! array_intersect(explode('/', $folder), ['.', '..']) && ! str_contains($folder, '//'), 'folder');
        self::must(! self::closed($folder), 'closed');
        $pattern = is_string($in['pattern'] ?? null) ? trim($in['pattern']) : '';
        self::must($pattern !== '' && strlen($pattern) <= 100 && preg_match('#[/\\\\\x00-\x1f]#', $pattern) !== 1, 'pattern');
        // "*" alone would clear whatever lies there, a world or a plugin as well.
        self::must(preg_match('/[\p{L}\p{N}]/u', $pattern) === 1, 'pattern_all');

        return ['folder' => $folder, 'pattern' => $pattern, 'days' => self::number($in['days'] ?? null, 1, 3650, 'days_old'), 'keep' => self::number($in['keep'] ?? 0, 0, 1000, 'keep')];
    }

    /** @param array<array-key, mixed> $in @return array<string, mixed> */
    private static function web(array $in): array
    {
        $url = is_string($in['url'] ?? null) ? trim($in['url']) : '';
        $parts = parse_url($url);
        self::must(strlen($url) <= 1000 && is_array($parts) && strtolower($parts['scheme'] ?? '') === 'https' && ($parts['host'] ?? '') !== '' && ! isset($parts['user']) && ! isset($parts['pass']) && preg_match('/[\s\x00-\x1f]/', $url) !== 1, 'url');
        $method = self::one($in['method'] ?? 'GET', ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], 'url');
        $web = ['method' => $method, 'url' => $url];
        if ($method !== 'GET') {
            $free = ($in['form'] ?? 'json') === 'free';
            $body = is_string($in['body'] ?? null) ? ($free ? str_replace("\r\n", "\n", $in['body']) : trim($in['body'])) : '';
            self::must(strlen($body) <= 10_000 && mb_check_encoding($body, 'UTF-8') && ! str_contains($body, "\0"), 'body_long');
            self::must($free || $body === '' || is_array(json_decode($body, true)), 'body');
            $web['body'] = $body;
            // Only when it is not what 1.0 sends: such a rule stays one that every version runs. What 1.0 does not have at all is said by "form", too.
            if ($free || $method !== 'POST') {
                $web['form'] = $free ? 'free' : 'json';
            }
        }
        $headers = self::headers($in['headers'] ?? []);

        return $web + ($headers === [] ? [] : ['headers' => $headers]);
    }

    /** Lines that say how a request is sent and to whom are not a person's to write. */
    private const array OWN_HEADERS = ['host', 'content-length', 'transfer-encoding', 'connection', 'keep-alive', 'upgrade', 'te', 'trailer', 'expect', 'proxy-authorization', 'proxy-connection', 'accept-encoding'];

    /** @return list<array{name: string, value: string}> */
    private static function headers(mixed $in): array
    {
        self::must(is_array($in) && array_is_list($in) && count($in) <= 10, 'headers');
        $all = [];
        foreach ($in as $one) {
            $name = is_string($one['name'] ?? null) ? trim($one['name']) : '';
            $value = is_string($one['value'] ?? null) ? trim($one['value']) : '';
            if ($name === '' && $value === '') {
                continue;
            }
            self::must(preg_match('/^[A-Za-z0-9!#$%&\'*+.^_`|~-]{1,60}$/D', $name) === 1 && preg_match('/^[\x20-\x7e]{1,1000}$/D', $value) === 1, 'headers');
            self::must(! in_array(strtolower($name), self::OWN_HEADERS, true), 'header_own', ['name' => $name]);
            self::must(! isset($all[strtolower($name)]), 'headers');
            $all[strtolower($name)] = ['name' => $name, 'value' => $value];
        }

        return array_values($all);
    }

    /** How this game says something to everybody: a command with {text} in it. */
    private static function with(mixed $in): string
    {
        $with = is_string($in) && trim($in) !== '' ? self::text($in, 1, 100, 'with') : 'say {text}';
        self::must(substr_count($with, '{text}') === 1, 'with');

        return $with;
    }

    private static function text(mixed $in, int $least, int $most, string $word, bool $lines = false): string
    {
        $text = is_string($in) ? trim($lines ? str_replace("\r\n", "\n", $in) : $in) : '';
        // A second line in a command would be a second command.
        self::must(mb_check_encoding($text, 'UTF-8') && mb_strlen($text) >= $least && mb_strlen($text) <= $most && preg_match($lines ? '/[\x00-\x09\x0b-\x1f\x7f]/' : '/[\x00-\x1f\x7f]/', $text) !== 1, $word);

        return $text;
    }

    /** @return list<int> */
    private static function days(mixed $in): array
    {
        $days = is_array($in) ? array_values(array_unique($in, SORT_REGULAR)) : [];
        self::must($days !== [] && array_all($days, fn (mixed $day): bool => is_int($day) && $day >= 0 && $day <= 6), 'days');
        sort($days);

        return $days;
    }

    private static function zone(mixed $in): string
    {
        self::must(is_string($in) && in_array($in, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true), 'zone');

        return $in;
    }

    public static function number(mixed $in, int $least, int $most, string $word): int
    {
        self::must(is_int($in) && $in >= $least && $in <= $most, $word, ['least' => $least, 'most' => $most]);

        return $in;
    }

    /**
     * @template T
     *
     * @param  list<T>  $all
     * @return T
     */
    public static function one(mixed $in, array $all, string $word): mixed
    {
        self::must(in_array($in, $all, true), $word);

        return $in;
    }

    /** @param array<string, string|int> $about */
    private static function must(bool $good, string $word, array $about = []): void
    {
        $good || throw new Refused($word, 422, $about);
    }
}
