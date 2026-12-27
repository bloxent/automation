<?php

declare(strict_types=1);

namespace Automation;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * A rule goes to other servers of the same person. Each server is asked anew: may this person make such a rule there, does its plan have the steps,
 * is there room. What one server refuses does not hold up the others.
 */
final class Spread
{
    /** Servers in one press, and in one answer of the list. */
    public const int MOST = 50;

    public function servers(Request $request, Server $server): JsonResponse
    {
        abort_unless($request->user()->can('ext.automation.manage', $server), 403);
        $word = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 100) : '';
        $all = [];
        $more = false;
        // A person can be a guest of many servers without the right to its rules, so more are read than shown.
        $query = $request->user()->accessibleServers()->where('servers.id', '!=', $server->id)
            ->when($word !== '', fn ($query) => $query->where(fn ($some) => $some->where('servers.name', 'like', '%'.addcslashes($word, '%_\\').'%')->orWhere('servers.uuidShort', $word)))
            ->with('egg:id,name')->orderBy('servers.name')->orderBy('servers.id')->limit(500);
        foreach ($query->get() as $one) {
            if (! $request->user()->can('ext.automation.manage', $one) || ! Allowed::open($one)) {
                continue;
            }
            if (count($all) >= self::MOST) {
                $more = true;
                break;
            }
            $all[] = ['id' => $one->uuidShort, 'name' => $one->name, 'game' => $one->egg->name, 'same' => $one->egg_id === $server->egg_id];
        }

        return new JsonResponse(['servers' => $all, 'more' => $more]);
    }

    public function store(Request $request, Server $server, int $rule): JsonResponse
    {
        abort_unless($request->user()->can('ext.automation.manage', $server), 403);
        $found = Rule::query()->where('server_id', $server->id)->findOrFail($rule);
        $wanted = $request->input('servers');
        throw_unless(is_array($wanted) && array_is_list($wanted) && $wanted !== [] && count($wanted) <= self::MOST && array_all($wanted, fn (mixed $one): bool => is_string($one)), new Refused('servers', about: ['least' => 1, 'most' => self::MOST]));
        $rules = self::together($found);
        $there = $request->user()->accessibleServers()->whereIn('servers.uuidShort', $wanted)->where('servers.id', '!=', $server->id)->get()->keyBy('uuidShort');
        $done = [];
        foreach (array_values(array_unique($wanted)) as $id) {
            $target = $there->get($id);
            try {
                // A server of somebody else and one that is not there are the same answer.
                throw_if($target === null || ! $request->user()->can('ext.automation.manage', $target) || ! Allowed::open($target), new Refused('no_server'));
                $done[] = ['id' => $id, 'count' => self::to($target, $request->user(), $rules, $request->boolean('on'))];
            } catch (Refused $problem) {
                $done[] = ['id' => $id, 'stop' => $problem->getMessage(), 'about' => (object) $problem->about];
            }
        }

        return new JsonResponse(['servers' => $done]);
    }

    /** The rule and every rule it runs, by their numbers. @return array<int, Rule> the rule itself first */
    private static function together(Rule $rule): array
    {
        $all = [$rule->id => $rule];
        for ($open = [$rule]; $open !== [];) {
            foreach (Shape::every(array_shift($open)->steps) as $step) {
                if ($step['type'] === 'rule' && ! isset($all[$step['rule']])) {
                    $next = Rule::query()->where('server_id', $rule->server_id)->find($step['rule']) ?? throw new Refused('rule');
                    $open[] = $all[$next->id] = $next;
                }
            }
        }

        return $all;
    }

    /** @param array<int, Rule> $rules */
    private static function to(Server $server, User $user, array $rules, bool $on): int
    {
        $withheld = Limits::withheld($server);
        foreach ($rules as $rule) {
            foreach ([...Shape::rights($rule->steps), ...Shape::sees($rule->starts), ...Cond::rights($rule->only['check'] ?? [])] as $right) {
                throw_unless($user->can($right, $server), new Refused('rights', 403, ['right' => $right]));
            }
            throw_if($rule->starts['type'] === 'console' && in_array('console', $withheld, true), new Refused('plan_console', 403));
            throw_if(array_intersect(array_column(Shape::every($rule->steps), 'type'), $withheld) !== [], new Refused('plan_action', 403));
        }

        return Begin::locked("save:$server->id", function () use ($server, $user, $rules, $on): int {
            throw_if(Rule::query()->where('server_id', $server->id)->count() + count($rules) > Limits::rulesFor($server), new Refused('full', 409, ['count' => Limits::rulesFor($server)]));
            Rule::query()->getConnection()->transaction(function () use ($server, $user, $rules, $on): void {
                $made = [];
                // Those that are run first: whoever runs a rule has to know its number, and what it needs of the panel.
                foreach (array_reverse($rules, true) as $id => $rule) {
                    $made[$id] = new Rule(['server_id' => $server->id, 'user_id' => $user->id, 'user_name' => $user->username, 'name' => $rule->name, 'on' => false, 'kind' => $rule->starts['type'], 'starts' => $rule->starts, 'only' => $rule->only, 'steps' => $rule->steps,
                        'ready_id' => $rule->ready_id, 'ready_version' => $rule->ready_version ?? 0, 'ready_own' => $rule->ready_own ?? false]);
                    $made[$id]->save();
                }
                foreach ($made as $id => $rule) {
                    $rule->steps = Shape::each($rule->steps, function (array $step) use ($made): array {
                        if ($step['type'] === 'rule') {
                            $step['rule'] = $made[$step['rule']]->id;
                        }

                        return $step;
                    });
                    $rule->on = $on && $id === array_key_first($rules);
                    $rule->plan();
                    $rule->save();
                }
            });
            Activity::event('server:automation.copy')->subject($server)->property('name', $rules[array_key_first($rules)]->name)->log();

            return count($rules);
        });
    }
}
