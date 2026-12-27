<?php

// What the second test of 1.2 found, with a pretended node: servers nobody uses, whose rights a given rule has, a ready rule that changed meanwhile.
// docker exec <panel> php <here>/tests/second.php   (1.2 has to be installed, any server of the egg "Test game" has to be there)
// Makes two servers in the tables only, and takes them away again. No node is asked and nothing is sent outside.
declare(strict_types=1);

use Automation\Begin;
use Automation\Eyes;
use Automation\Quiet;
use Automation\Ready;
use Automation\Rest;
use Automation\Resting;
use Automation\Rests;
use Automation\Rule;
use Automation\Run;
use Automation\Sleep;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;

require __DIR__.'/stand.php';

$clean = function (): void {
    Server::query()->where('name', 'like', 'Automation second%')->get()->each(fn (Server $one) => $one->forceDelete());
    Ready::query()->where('name', 'like', 'second %')->delete();
    Rest::query()->where('name', 'like', 'second %')->delete();
    User::query()->where('username', 'like', 'autosecond-%')->delete();
    Allocation::query()->where('ip_alias', 'autosecond')->delete();
};
$clean();
$person = fn (string $name, bool $admin = false): User => User::query()->forceCreate(['uuid' => (string) Str::uuid(), 'username' => "autosecond-$name", 'email' => "autosecond-$name@example.test", 'name_first' => 'Test', 'name_last' => $name, 'password' => Str::random(60), 'language' => 'en', 'root_admin' => $admin]);
[$admin, $owner, $helper] = [$person('admin', true), $person('owner'), $person('helper')];
$model = Server::query()->where('egg_id', Egg::query()->where('name', 'Test game')->value('id'))->whereNull('status')->firstOrFail();
$port = 47970;
$make = function (string $name) use ($model, $owner, &$port): Server {
    // 127.0.0.1 and a port nobody listens on: how many play is not known.
    $place = Allocation::query()->forceCreate(['node_id' => $model->node_id, 'ip' => '127.0.0.1', 'ip_alias' => 'autosecond', 'port' => $port++]);
    $uuid = (string) Str::uuid();
    $server = $model->replicate(['external_id'])->forceFill(['uuid' => $uuid, 'uuidShort' => substr($uuid, 0, 8), 'name' => "Automation second $name", 'owner_id' => $owner->id, 'allocation_id' => $place->id, 'status' => null]);
    $server->save();
    $place->forceFill(['server_id' => $server->id])->save();

    return $server->fresh();
};
$others = [Ready::query()->where('fresh', true)->pluck('id'), Rest::query()->pluck('mode', 'id')];
Ready::query()->whereKey($others[0])->update(['fresh' => false]);
Rest::query()->update(['mode' => 'off']);
$planner = Cache::lock('laravel_unique_job:'.Resting::class.':', 600);
for ($n = 0; $n < 90 && ! $planner->get(); $n++) {
    sleep(1);
}

// The node: what it says of each server, and what it was told to do.
$node = [];
$told = [];
$silent = false;
Http::fake(function ($request) use (&$node, &$told, &$silent) {
    $path = (string) parse_url($request->url(), PHP_URL_PATH);
    if ($silent) {
        return Http::response('', 504);
    }
    $of = fn (string $uuid): array => ['state' => $node[$uuid]['state'] ?? 'offline', 'configuration' => ['uuid' => $uuid],
        'utilization' => ['uptime' => ($node[$uuid]['uptime'] ?? 0) * 1000, 'cpu_absolute' => $node[$uuid]['cpu'] ?? 0, 'memory_bytes' => $node[$uuid]['memory'] ?? 0, 'disk_bytes' => 0, 'state' => $node[$uuid]['state'] ?? 'offline', 'network' => ['rx_bytes' => $node[$uuid]['bytes'] ?? 0, 'tx_bytes' => 0]]];
    if ($path === '/api/servers') {
        return Http::response(array_map($of, array_keys($node)));
    }
    if ($request->method() === 'POST') {
        $told[] = [basename($path), $request->data()['action'] ?? $request->data()['commands'][0] ?? null];

        return Http::response('', 204);
    }

    return Http::response($of(explode('/', $path)[3] ?? ''));
});

try {
    $a = $make('A');
    $b = $make('B');
    $url = "/api/client/servers/$a->uuid/extensions/automation";
    $admins = '/api/admin/extensions/automation';
    $say = ['type' => 'command', 'text' => 'say hello', 'go_on' => false];
    $body = fn (array $steps, array $when = ['type' => 'hand'], string $name = 'second test'): array => ['name' => $name, 'when' => $when, 'only' => (object) [], 'steps' => $steps, 'on' => true];

    // Servers nobody uses
    $rest = fn (array $more = []): array => $more + ['name' => 'second rest', 'mode' => 'stop', 'eggs' => null, 'nodes' => null, 'minutes' => 60, 'cpu' => 10, 'net' => 5, 'warn' => 10, 'say' => null, 'mail' => false, 'stay' => 2];
    $id = (int) ask($admin, 'POST', "$admins/rests", $rest())[1]['id'];
    $quiet = fn (): ?Quiet => Quiet::query()->find($a->id);
    $calm = ['state' => 'running', 'uptime' => 90_000, 'cpu' => 1, 'memory' => 200 * 1024 * 1024, 'bytes' => 5_000_000];
    // A minute later: the server has a little more traffic, and the look before is a minute old.
    $minute = function (array $is = []) use (&$node, $a): void {
        Quiet::query()->whereKey($a->id)->update(['seen' => time() - 60]);
        $node[$a->uuid] = $is + ['uptime' => $node[$a->uuid]['uptime'] + 60, 'bytes' => $node[$a->uuid]['bytes'] + 3000] + $node[$a->uuid];
        Rests::look(microtime(true) + 20);
    };
    $ripe = fn (int $since, ?int $warned) => Quiet::query()->whereKey($a->id)->update(['since' => time() - $since, 'warned' => $warned === null ? null : time() - $warned]);
    $begin = function (array $is = []) use (&$node, &$told, $a, $calm, $minute): void {
        // Nobody did anything here in the panel: what is asked above is done as a person, and what a job writes down is not.
        app('auth')->forgetGuards();
        ActivityLog::query()->whereHas('subjects', fn ($query) => $query->where('subject_id', $a->id)->where('subject_type', $a->getMorphClass()))->delete();
        Quiet::query()->whereKey($a->id)->delete();
        Sleep::query()->where('server_id', $a->id)->delete();
        $told = [];
        $node[$a->uuid] = $is + $calm;
        Rests::look(microtime(true) + 20);
        $minute();
    };

    $begin();
    is('quiet since the first look', true, $quiet()?->since !== null);
    $ripe(3001, null);
    $minute();
    is('warned, not stopped', [true, []], [$quiet()?->warned !== null, $told]);
    $ripe(3700, 700);
    $minute();
    is('stopped', [['power', 'stop']], $told);

    $begin(['memory' => 9 * 1024 ** 3]);
    $ripe(3700, 700);
    $minute();
    is('a server that holds 9 GB is stopped as well', [[['power', 'stop']], 9 * 1024 ** 3], [$told, Sleep::query()->where('server_id', $a->id)->value('memory')]);

    $begin();
    $ripe(3700, 700);
    $minute(['uptime' => 40, 'bytes' => $node[$a->uuid]['bytes'] + 9000]);
    is('started anew a moment ago, by whomever: not stopped', [[], null, null], [$told, $quiet()?->since, $quiet()?->warned]);
    $minute();
    is('and the time runs from there', true, $quiet()?->since !== null && $quiet()->since > time() - 130);

    $begin();
    $minute(['bytes' => 0]);
    $minute(['bytes' => 0]);
    $minute(['bytes' => 0]);
    is('a node that counts no traffic at all: not known, so not quiet', null, $quiet()?->since);

    $begin();
    $ripe(3700, 700);
    $silent = true;
    Rests::look(microtime(true) + 20);
    $silent = false;
    Cache::forget("automation:silent:$a->node_id");
    Quiet::query()->whereKey($a->id)->update(['seen' => time() - 400]);
    Rests::look(microtime(true) + 20);
    is('the node was silent, or the panel off: it begins anew', [[], null, null], [$told, $quiet()?->since, $quiet()?->warned]);

    $begin();
    $ripe(3700, 700);
    Quiet::query()->whereKey($a->id)->update(['seen' => time() + 3000]);
    Rests::look(microtime(true) + 20);
    is('the clock went back: it begins anew', [[], null], [$told, $quiet()?->since]);

    $begin();
    $ripe(3700, 700);
    $a->forceFill(['status' => 'installing'])->save();
    $minute();
    is('while it is installed nothing is stopped', [], $told);
    $a->forceFill(['status' => null])->save();

    // The owner of the panel changes the rule after a warning
    $begin();
    $ripe(3001, null);
    $minute();
    $ripe(3700, 70);
    ask($admin, 'PUT', "$admins/rests/$id", $rest(['minutes' => 30, 'warn' => 1, 'say' => 'say {minutes}']));
    $minute();
    is('another time than people were told: they are warned anew', [[['commands', 'say 1']], true], [$told, $quiet()?->warned > time() - 5]);
    $begin();
    $ripe(3700, 700);
    $second = (int) ask($admin, 'POST', "$admins/rests", $rest(['name' => 'second other', 'nodes' => [$a->node_id], 'warn' => 5]))[1]['id'];
    $minute();
    is('another rule counts now: warned by that one first', [[], true], [$told, $quiet()?->warned > time() - 5]);
    ask($admin, 'DELETE', "$admins/rests/$second");
    ask($admin, 'DELETE', "$admins/rests/$id");
    Sleep::query()->where('server_id', $a->id)->delete();
    is('without a rule nothing is left to do', false, Rests::waits());

    // Whose rights a given rule has
    Bus::fake();
    $ready = fn (string $text, array $more = []): array => $more + $body([['type' => 'command', 'text' => $text]], name: 'second ready') + ['about' => '', 'eggs' => null, 'nodes' => null, 'fresh' => true];
    [, $said] = ask($admin, 'POST', "$admins/ready", $ready('say one'));
    $first = (int) $said['id'];
    is('given', 1, Ready::give($a));
    $given = Rule::query()->where('server_id', $a->id)->where('ready_id', $first)->firstOrFail();
    is('it acts for the owner', [true, true, $owner->id], [$given->given, $given->on, $given->user()?->id]);
    Subuser::query()->forceCreate(['user_id' => $helper->id, 'server_id' => $a->id, 'permissions' => ['websocket.connect', 'ext.automation.view', 'ext.automation.manage', 'control.console']]);
    // What 1.1 does when a helper changes it there: it knows neither "given" nor "ready_id".
    $steps = [['type' => 'files', 'go_on' => false, 'folder' => 'world', 'pattern' => 'level*', 'days' => 1, 'keep' => 0]];
    Rule::query()->toBase()->where('id', $given->id)->update(['kind' => 'hand', 'on' => true, 'starts' => '{"type":"hand"}', 'only' => '[]', 'steps' => Crypt::encryptString((string) json_encode($steps)), 'plus' => null, 'plus_kind' => null, 'plus_on' => false, 'user_id' => $helper->id, 'user_name' => $helper->username]);
    $changed = Rule::query()->findOrFail($given->id);
    is('changed by a helper on 1.1: it acts for the helper, not for the owner', [false, $helper->id], [$changed->given, $changed->user()?->id]);
    is('and so it may not do that', false, Begin::may($changed->user(), $a->fresh(), $changed));
    $changed->delete();
    Ready::give($a);
    $given = Rule::query()->where('server_id', $a->id)->where('ready_id', $first)->firstOrFail();
    is('1.1 finds nothing to run in a given rule', [Rule::NEWEST, 0, 1], (fn (object $row): array => [$row->kind, (int) $row->on, (int) $row->plus_on])(Rule::query()->toBase()->find($given->id)));
    is('the helper switches it on: from now on it acts for them', [200, false, $helper->id], (fn (array $r): array => [$r[0], $r[1]['given'] ?? null, $given->fresh()->user()?->id])(ask($helper, 'PUT', "$url/rules/$given->id/on", ['on' => true])));
    Subuser::query()->where('server_id', $a->id)->delete();
    is('the helper is removed: it runs no more and says why', [null, false, 'rights'], [Begin::rule($given->fresh(), ['type' => 'hand'], 'x:1'), $given->fresh()->on, $given->fresh()->note]);
    $given->delete();

    // What a person has read about is what they get
    ask($admin, 'PUT', "$admins/ready/$first", $ready('stop'));
    is('taken by an old page: refused', [409, 'ready_newer', 0], (fn (array $r): array => [$r[0], $r[1]['stop'] ?? null, Rule::query()->where('server_id', $a->id)->count()])(ask($owner, 'POST', "$url/ready/$first", ['version' => 1])));
    is('without saying what was read: refused', 409, ask($owner, 'POST', "$url/ready/$first")[0]);
    is('the one that was read', [201, 'stop'], (fn (array $r): array => [$r[0], Rule::query()->find($r[1]['id'] ?? 0)?->steps[0]['text']])(ask($owner, 'POST', "$url/ready/$first", ['version' => 2])));

    // Once for each version, also when the rule gets another name
    $update = (int) ask($owner, 'POST', "$url/rules", $body([$say], ['type' => 'update', 'of' => 'build', 'tell' => false], 'second update'))[1]['id'];
    Rule::query()->whereKey($update)->toBase()->update(['memory' => '{"version":"123"}']);
    ask($owner, 'PUT', "$url/rules/$update", $body([$say], ['type' => 'update', 'of' => 'build', 'tell' => false], 'second name'));
    is('another name: the version it spoke of is not forgotten', ['version' => '123'], Rule::query()->find($update)->memory);
    ask($owner, 'PUT', "$url/rules/$update", $body([$say], ['type' => 'update', 'of' => 'version', 'tell' => false], 'second name'));
    is('waiting for something else: it begins anew', [], Rule::query()->find($update)->memory);

    // "Seems unused" and people are there
    Cache::forget("automation:mute:$a->id");
    $idle = (int) ask($owner, 'POST', "$url/rules", $body([$say], ['type' => 'idle', 'minutes' => 10, 'cpu' => 10, 'net' => 5], 'second idle'))[1]['id'];
    $listen = stream_socket_server('tcp://127.0.0.1:'.$a->allocation->port);
    // One game client asks, one answer: three play.
    $child = pcntl_fork();
    if ($child === 0) {
        while ($line = @stream_socket_accept($listen, 60)) {
            fread($line, 1024);
            $text = '{"players":{"online":3,"max":20}}';
            $body = "\0".chr(strlen($text)).$text;
            fwrite($line, chr(strlen($body)).$body);
            fclose($line);
        }
        posix_kill(getmypid(), SIGKILL);
    }
    DB::reconnect();
    $node = [$a->uuid => $calm];
    $since = fn () => Rule::query()->whereKey($idle)->toBase()->update(['memory' => json_encode(['seen' => time() - 60, 'bytes' => 4_990_000, 'net' => 100, 'since' => time() - 700, 'loud' => null])]);
    $since();
    Eyes::look(microtime(true) + 20);
    is('three play with little load: not unused', [0, null], [Run::query()->where('rule_id', $idle)->count(), Rule::query()->find($idle)->memory['since'] ?? null]);
    posix_kill($child, SIGKILL);
    pcntl_waitpid($child, $state);
    fclose($listen);
    $since();
    Eyes::look(microtime(true) + 20);
    is('nobody can say how many: its processor and network count', 1, Run::query()->where('rule_id', $idle)->count());
} finally {
    $planner->release();
    Ready::query()->whereKey($others[0])->update(['fresh' => true]);
    foreach ($others[1] as $one => $mode) {
        Rest::query()->whereKey($one)->update(['mode' => $mode]);
    }
    $clean();
}
done();
