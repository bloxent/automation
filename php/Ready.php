<?php

declare(strict_types=1);

namespace Automation;

use Illuminate\Database\Eloquent\Model;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * A ready rule: the owner of the panel publishes it, people of a server take it with one press. What they get is a copy that belongs to them.
 *
 * It never acts for the owner of the panel. Whoever takes one is the person it acts for, with their rights, checked when it is taken, at every start and
 * at every step. One that is given to a new server by itself acts for whoever owns that server.
 *
 * @property int $id
 * @property string $name
 * @property string $about
 * @property array<string, mixed> $starts
 * @property array<string, mixed> $only
 * @property list<array<string, mixed>> $steps
 * @property list<int>|null $eggs
 * @property list<int>|null $nodes
 * @property bool $on people see it
 * @property bool $fresh new servers get it by themselves
 * @property int $version
 */
final class Ready extends Model
{
    /** Ready rules a panel may have. */
    public const int MOST = 200;

    protected $table = 'automation_ready';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['starts' => 'array', 'only' => 'array', 'steps' => 'encrypted:array', 'eggs' => 'array', 'nodes' => 'array', 'on' => 'boolean', 'fresh' => 'boolean', 'version' => 'integer'];
    }

    /** @param array<array-key, mixed> $in @return bool whether what it does changed, and not only its words or for whom it is */
    public function read(array $in): bool
    {
        $about = is_string($in['about'] ?? null) ? trim((string) preg_replace('/[\x00-\x1f\x7f]+/', ' ', $in['about'])) : '';
        throw_if(mb_strlen($about) > 300, new Refused('about'));
        $rule = Shape::rule($in);
        // The rules of a server have numbers of their own.
        foreach ($rule['steps'] as $place => $step) {
            throw_if(array_any(Shape::every([$step]), fn (array $one): bool => $one['type'] === 'rule'), new Refused('ready_rule', about: ['step' => $place]));
        }
        $changed = $this->exists && [$rule['starts'], $rule['only'], $rule['steps']] != [$this->starts, $this->only, $this->steps];
        $this->fill($rule + ['about' => $about, 'eggs' => Scope::read($in['eggs'] ?? null, \Pterodactyl\Models\Egg::class), 'nodes' => Scope::read($in['nodes'] ?? null, \Pterodactyl\Models\Node::class),
            'on' => ($in['on'] ?? true) === true, 'fresh' => ($in['fresh'] ?? false) === true, 'version' => ($this->version ?? 1) + ($changed ? 1 : 0)]);

        return $changed;
    }

    public function fits(Server $server): bool
    {
        return Scope::fits($this->eggs, $this->nodes, $server);
    }

    /** @return array<string, mixed> */
    public function shown(bool $whole): array
    {
        return $this->only(['id', 'name', 'about', 'only', 'version']) + ['when' => $this->starts, 'steps' => $whole ? $this->steps : Rule::masked($this->steps)];
    }

    /** A copy for this server. "given": nobody pressed anything, so it acts for whoever owns the server. */
    public function copy(Server $server, User $user, bool $given): Rule
    {
        $rule = new Rule(['server_id' => $server->id, 'user_id' => $user->id, 'user_name' => $user->username, 'name' => $this->name, 'on' => true, 'kind' => $this->starts['type'], 'starts' => $this->starts, 'only' => $this->only,
            'steps' => $this->steps, 'ready_id' => $this->id, 'ready_version' => $this->version, 'given' => $given]);
        $rule->plan();

        return $rule;
    }

    /** New servers get what is for them. What the plan of the server leaves out is not given: it would only fail. */
    public static function give(Server $server): int
    {
        $given = 0;
        foreach (self::query()->where('on', true)->where('fresh', true)->orderBy('id')->get() as $ready) {
            if (! $ready->fits($server) || ! Allowed::open($server) || Rule::query()->where('server_id', $server->id)->where('ready_id', $ready->id)->exists()
                || Rule::query()->where('server_id', $server->id)->count() >= Limits::rulesFor($server)) {
                continue;
            }
            $withheld = Limits::withheld($server);
            if ($ready->starts['type'] === 'console' && in_array('console', $withheld, true) || array_intersect(array_column(Shape::every($ready->steps), 'type'), $withheld) !== []) {
                continue;
            }
            $ready->copy($server, $server->user, true)->save();
            $given++;
        }

        return $given;
    }

    /** How many use each: servers, how many of them an older version, how many changed it. @return array<int, array{used: int, older: int, own: int}> */
    public static function counts(): array
    {
        $all = [];
        foreach (Rule::query()->toBase()->join('automation_ready', 'automation_ready.id', '=', 'automation_rules.ready_id')->groupBy('ready_id')
            ->selectRaw('ready_id, count(distinct server_id) as used, sum(ready_version < automation_ready.version) as older, sum(ready_own) as own')->get() as $one) {
            $all[$one->ready_id] = ['used' => (int) $one->used, 'older' => (int) $one->older, 'own' => (int) $one->own];
        }

        return $all;
    }
}
