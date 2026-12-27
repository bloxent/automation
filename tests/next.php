<?php

// What 1.2 added, on a real node: file steps, web requests, retries, pause, copies, ready rules, new servers, updates, servers nobody uses.
// docker exec <panel> php <here>/tests/next.php   (1.2 has to be installed, "Test game" of the stand has to be there)
// Makes three servers of its own and takes them away again. Asks https://api.steamcmd.net once and https://example.com a few times.
declare(strict_types=1);

use Automation\Count;
use Automation\Fetching;
use Automation\Newer;
use Automation\Quiet;
use Automation\Ready;
use Automation\Rest;
use Automation\Rests;
use Automation\Resting;
use Automation\Rule;
use Automation\Run;
use Automation\Sleep;
use Automation\Steps;
use Automation\Watched;
use Automation\Work;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Contracts\Servers\CreatesServers;
use Pterodactyl\Contracts\Servers\DeletesServers;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Backup;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Node as PanelNode;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\ServerVariable;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;

require __DIR__.'/stand.php';

$until = function (callable $good, int $seconds = 60): bool {
    for ($end = time() + $seconds; time() < $end; usleep(500_000)) {
        if ($good()) {
            return true;
        }
    }

    return false;
};
$clean = function (): void {
    foreach (Server::query()->where('name', 'like', 'Automation next%')->get() as $old) {
        Rule::query()->where('server_id', $old->id)->delete();
        Run::query()->where('server_id', $old->id)->delete();
        app(DeletesServers::class)->withForce()->delete($old);
    }
    Ready::query()->where('name', 'like', 'next test%')->delete();
    Rest::query()->where('name', 'like', 'next test%')->delete();
    User::query()->where('username', 'like', 'autonext-%')->delete();
    Egg::query()->where('name', 'Automation next egg')->get()->each(function (Egg $egg): void {
        EggVariable::query()->where('egg_id', $egg->id)->delete();
        $egg->delete();
    });
    Allocation::query()->where('ip_alias', 'autonext')->delete();
};
$clean();
if (($argv[1] ?? '') === 'clean') {
    exit("Cleaned.\n");
}
$person = fn (string $name, bool $admin = false): User => User::query()->forceCreate(['uuid' => (string) Str::uuid(), 'username' => "autonext-$name", 'email' => "autonext-$name@example.test", 'name_first' => 'Test', 'name_last' => $name, 'password' => Str::random(60), 'language' => 'en', 'root_admin' => $admin]);
[$admin, $owner, $helper, $viewer, $stranger] = [$person('admin', true), $person('owner'), $person('helper'), $person('viewer'), $person('stranger')];
$game = Egg::query()->where('name', 'Test game')->firstOrFail();
$port = 47870;
$make = function (string $name, Egg $egg, User $owner) use (&$port): Server {
    $place = Allocation::query()->forceCreate(['node_id' => PanelNode::query()->value('id'), 'ip' => '127.0.0.1', 'ip_alias' => 'autonext', 'port' => $port++]);

    return app(CreatesServers::class)->create(['name' => $name, 'description' => '', 'owner_id' => $owner->id, 'egg_id' => $egg->id, 'image' => '~byteprint-game:1', 'startup' => 'python /game.py', 'environment' => [],
        'memory' => 256, 'swap' => 0, 'disk' => 500, 'io' => 500, 'cpu' => 100, 'database_limit' => 0, 'allocation_limit' => 1, 'backup_limit' => 2, 'allocation_id' => $place->id]);
};
// What is sent to the queue meanwhile is not worked: the pieces of a run are worked here.
$held = function (Closure $do): void {
    $real = Bus::getFacadeRoot();
    Bus::fake();
    try {
        $do();
    } finally {
        Bus::swap($real);
    }
};
$others = Ready::query()->where('fresh', true)->pluck('id');
Ready::query()->whereKey($others)->update(['fresh' => false]);

try {
    // Nothing set up, nothing done
    $jobs = collect(app(Schedule::class)->events())->filter(fn ($one): bool => str_starts_with((string) $one->description, 'automation:'))->keyBy('description');
    if (Rule::query()->doesntExist() && Rest::query()->doesntExist() && Sleep::query()->doesntExist()) {
        $busy = $jobs->filter(fn ($one, string $name): bool => $one->filtersPass(app()))->keys()->all();
        is('nothing set up: no job of ours runs', [], $busy);
    } else {
        echo "\"nothing set up\" was not tried: this panel has rules\n";
    }

    // Ready rules: only the owner of the panel
    $admins = '/api/admin/extensions/automation';
    $say = ['type' => 'command', 'text' => 'say hello', 'go_on' => false];
    $write = fn (string $path, string $text = 'one', string $how = 'new', array $more = []): array => ['type' => 'write', 'path' => $path, 'how' => $how, 'text' => $text] + $more;
    $body = fn (array $steps, array $when = ['type' => 'hand'], array $only = [], string $name = 'next test'): array => ['name' => $name, 'when' => $when, 'only' => (object) $only, 'steps' => $steps, 'on' => true];
    foreach ([['GET', ''], ['POST', '/ready'], ['GET', '/ready/1'], ['PUT', '/ready/1'], ['DELETE', '/ready/1'], ['GET', '/ready/1/servers'], ['POST', '/times'], ['POST', '/rests'], ['PUT', '/rests/1'], ['DELETE', '/rests/1'], ['GET', '/rests/1/servers']] as [$method, $path]) {
        is("owner page as a customer: $method $path", 403, ask($owner, $method, $admins.$path)[0]);
    }
    is('owner page', 200, ask($admin, 'GET', $admins)[0]);
    is('times for the form', 5, count(ask($admin, 'POST', "$admins/times", ['at' => ['kind' => 'daily', 'times' => ['04:00'], 'zone' => 'Europe/Vienna']])[1]['times'] ?? []));
    $ready = fn (array $steps, array $more = [], string $name = 'next test ready'): array => $more + $body($steps, name: $name) + ['about' => 'Good for all', 'eggs' => null, 'nodes' => null, 'fresh' => false];
    [$status, $said] = ask($admin, 'POST', "$admins/ready", $ready([$write('hello.txt')], ['fresh' => true]));
    is('publish', [201, 1, 0], [$status, $said['version'] ?? null, $said['used'] ?? null]);
    $first = (int) $said['id'];
    is('a ready rule cannot run a rule', [422, 'ready_rule'], (fn (array $a): array => [$a[0], $a[1]['stop'] ?? null])(ask($admin, 'POST', "$admins/ready", $ready([['type' => 'rule', 'rule' => 1]]))));
    is('eggs that are not there', [422, 'scope'], (fn (array $a): array => [$a[0], $a[1]['stop'] ?? null])(ask($admin, 'POST', "$admins/ready", $ready([$say], ['eggs' => [999999]]))));
    is('no egg at all', [422, 'scope'], (fn (array $a): array => [$a[0], $a[1]['stop'] ?? null])(ask($admin, 'POST', "$admins/ready", $ready([$say], ['eggs' => []]))));

    // A new server gets it by itself, and it acts for the owner of the server
    $a = $make('Automation next A', $game, $owner);
    $b = $make('Automation next B', $game, $owner);
    is('installed', true, $until(fn (): bool => $a->fresh()->status === null && $b->fresh()->status === null, 120));
    is('given to the new server', true, $until(fn (): bool => Rule::query()->where('server_id', $a->id)->where('ready_id', $first)->exists(), 60));
    $a = $a->fresh();
    $b = $b->fresh();
    $url = "/api/client/servers/$a->uuid/extensions/automation";
    $given = Rule::query()->where('server_id', $a->id)->where('ready_id', $first)->firstOrFail();
    is('it acts for the owner of the server', [true, $owner->id], [$given->given, $given->user()?->id]);
    is('given once', 0, Ready::give($a));
    $a->forceFill(['owner_id' => $stranger->id])->save();
    is('the server has a new owner: it acts for that one', $stranger->id, $given->fresh()->user()?->id);
    $a->forceFill(['owner_id' => $owner->id])->save();
    $a = $a->fresh();
    $files = Daemon::server($a)->files();
    $read = fn (string $path): ?string => rescue(fn () => $files->getContent($path), null, false);
    $listing = fn (string $folder = '/'): array => array_column($files->getDirectory($folder), 'name');

    /** Makes a rule, runs it here and gives the run. */
    $go = function (array $steps, array $only = [], ?User $as = null) use ($held, $url, $owner, $body): Run {
        [$status, $said] = ask($as ?? $owner, 'POST', "$url/rules", $body($steps, only: $only));
        if ($status !== 201) {
            echo 'not made: ', json_encode($said), "\n";
        }
        $run = new Run;
        $held(function () use (&$run, $as, $owner, $url, $said): void {
            [, $began] = ask($as ?? $owner, 'POST', "$url/rules/{$said['id']}/run");
            $run = Run::query()->findOrFail($began['id'] ?? 0);
            for ($n = 0; $n < 60 && $run->status === 'running'; $n++) {
                // The time of a "wait", and of the pause before another try, is over.
                $data = (array) $run->data;
                foreach (['until', 'pause'] as $key) {
                    isset($data[$key]) && $data[$key] = time() - 1;
                }
                $run->forceFill(['data' => $data, 'wake_at' => null, 'busy_at' => null])->save();
                (new Work($run->id, $run->turn))->handle(app(Steps::class));
                $run = $run->fresh();
                usleep(300_000);
            }
        });
        ask($owner, 'DELETE', "$url/rules/{$said['id']}");

        return $run;
    };
    $end = fn (Run $run): array => [$run->status, ...array_map(fn (array $one): string => $one['status'].(isset($one['note']) ? ":{$one['note']}" : ''), $run->log)];

    // Files
    is('write a file in a new folder', ['done', 'done'], $end($go([$write('notes/one.txt', "hello {server}\n")])));
    is('its words', "hello Automation next A\n", $read('/notes/one.txt'));
    is('add to it', ['done', 'done'], $end($go([$write('notes/one.txt', 'more', 'add')])));
    is('both', "hello Automation next A\nmore", str_replace("\n\n", "\n", trim((string) $read('/notes/one.txt'))));
    is('copy', ['done', 'done'], $end($go([['type' => 'copy', 'from' => 'notes/one.txt', 'to' => 'notes/two.txt', 'there' => 'stop']])));
    is('the copy is the same', $read('/notes/one.txt'), $read('/notes/two.txt'));
    is('nothing else lies there', ['one.txt', 'two.txt'], (function () use ($listing): array {
        $all = $listing('/notes');
        sort($all);

        return $all;
    })());
    is('no copy over a file', ['failed', 'failed:exists'], $end($go([['type' => 'copy', 'from' => 'notes/one.txt', 'to' => 'notes/two.txt', 'there' => 'stop']])));
    $files->putContent('/notes/one.txt', 'newer');
    is('unless it is wanted', ['done', 'done'], $end($go([['type' => 'copy', 'from' => 'notes/one.txt', 'to' => 'notes/two.txt', 'there' => 'replace']])));
    is('replaced', 'newer', $read('/notes/two.txt'));
    is('copy to a name with the date', ['done', 'done'], $end($go([['type' => 'copy', 'from' => 'notes/one.txt', 'to' => 'old/one-{date}.txt', 'there' => 'stop']])));
    is('the date is in it', ['one-'.gmdate('Y-m-d').'.txt'], $listing('/old'));
    is('a folder is not copied', ['failed', 'failed:is_folder'], $end($go([['type' => 'copy', 'from' => 'notes', 'to' => 'notes2', 'there' => 'stop']])));
    is('no such file', ['failed', 'failed:no_file'], $end($go([['type' => 'copy', 'from' => 'nowhere.txt', 'to' => 'x.txt', 'there' => 'stop']])));
    is('move', ['done', 'done'], $end($go([['type' => 'move', 'from' => 'notes/two.txt', 'to' => 'moved/deep/two.txt', 'there' => 'stop']])));
    is('it is there and no longer here', ['newer', null], [$read('/moved/deep/two.txt'), $read('/notes/two.txt')]);
    is('a folder can be renamed', ['done', 'done'], $end($go([['type' => 'move', 'from' => 'moved', 'to' => 'moved-2', 'there' => 'stop']])));
    is('with what is in it', 'newer', $read('/moved-2/deep/two.txt'));
    is('a folder is never replaced', ['failed', 'failed:is_folder'], $end($go([['type' => 'move', 'from' => 'notes/one.txt', 'to' => 'moved-2', 'there' => 'replace']])));
    $files->putContent('/big.bin', str_repeat('x', 5_000_000));
    is('a larger file is copied whole', ['done', 'done', 5_000_000], (function () use ($go, $end, $files): array {
        $run = $go([['type' => 'copy', 'from' => 'big.bin', 'to' => 'big-2.bin', 'there' => 'stop']]);

        return [...$end($run), collect($files->getDirectory('/'))->firstWhere('name', 'big-2.bin')['size'] ?? null];
    })());

    // Attacks on paths
    foreach (['../x', '/../x', 'a/../../x', "a\0b", '', '.', 'a//../b', str_repeat('a/', 300).'x', "a\nb"] as $path) {
        is('path refused: '.json_encode(substr($path, 0, 20)), [422, true], (fn (array $r): array => [$r[0], in_array($r[1]['stop'] ?? null, ['path', 'closed'], true)])(ask($owner, 'POST', "$url/rules", $body([$write($path)]))));
    }
    foreach (['.trash', '.versions', '.market', '/.trash', './.versions', 'x/../.saves'] as $closed) {
        is("closed folder $closed", 422, ask($owner, 'POST', "$url/rules", $body([$write("$closed/x.txt")]))[0]);
    }
    is('a file moved into itself', 422, ask($owner, 'POST', "$url/rules", $body([['type' => 'move', 'from' => 'a', 'to' => 'a/b', 'there' => 'stop']]))[0]);

    // Conditions
    $if = fn (array $one): array => ['type' => 'branch', 'match' => 'all', 'if' => [$one], 'then' => [$write('t-then.txt')], 'else' => [$write('t-else.txt')]];
    $side = function (array $before, array $one) use ($go, $if, $files, $listing): string {
        $go([...$before, $if($one)]);
        $there = $listing();
        rescue(fn () => $files->deleteFiles('/', array_values(array_intersect($there, ['t-then.txt', 't-else.txt']))), report: false);

        return in_array('t-then.txt', $there, true) ? 'then' : (in_array('t-else.txt', $there, true) ? 'else' : 'none');
    };
    is('file there', 'then', $side([], ['type' => 'file', 'path' => 'notes/one.txt', 'is' => 'there']));
    is('file not there', 'then', $side([], ['type' => 'file', 'path' => 'notes/none.txt', 'is' => 'missing']));
    is('in a folder that is not there', 'then', $side([], ['type' => 'file', 'path' => 'none/none.txt', 'is' => 'missing']));
    is('larger than 4 MB', 'then', $side([], ['type' => 'file', 'path' => 'big.bin', 'is' => 'over', 'mb' => 4]));
    is('not larger than 5 MB', 'else', $side([], ['type' => 'file', 'path' => 'big.bin', 'is' => 'over', 'mb' => 5]));
    is('fewer than 1 backup', 'then', $side([], ['type' => 'backups', 'is' => 'fewer', 'count' => 1]));
    is('at least 1 backup', 'else', $side([], ['type' => 'backups', 'is' => 'atleast', 'count' => 1]));
    $fails = ['type' => 'copy', 'from' => 'nowhere', 'to' => 'x', 'there' => 'stop', 'go_on' => true];
    is('the step before failed', 'then', $side([$fails], ['type' => 'before', 'is' => 'failed']));
    is('the step before worked', 'then', $side([$write('t.txt')], ['type' => 'before', 'is' => 'worked']));
    is('nothing before the first', [422, 'before_first'], (fn (array $r): array => [$r[0], $r[1]['stop'] ?? null])(ask($owner, 'POST', "$url/rules", $body([$if(['type' => 'before', 'is' => 'failed'])]))));

    // Web: any body, headers, guarded addresses, retries
    $web = fn (array $more): array => $more + ['type' => 'web', 'method' => 'GET', 'url' => 'https://example.com/', 'form' => 'json', 'body' => '', 'headers' => [], 'go_on' => false];
    is('a web request with a header', ['done', 'done'], $end($go([$web(['headers' => [['name' => 'X-Test', 'value' => 'a']]])])));
    is('the header is kept secret in the list', false, str_contains((string) json_encode(ask($owner, 'POST', "$url/rules", $body([$web(['headers' => [['name' => 'X-Key', 'value' => 'hidden-word']]])], name: 'next secret'))[1]), 'hidden-word'));
    $secret = Rule::query()->where('server_id', $a->id)->where('name', 'next secret')->firstOrFail();
    is('and encrypted in the table', false, str_contains((string) json_encode(DB::table('automation_rules')->find($secret->id)), 'hidden-word'));
    foreach (['Host', 'content-length', 'Transfer-Encoding', "X\r\nY", 'X Y', ''] as $name) {
        is('header refused '.json_encode($name), 422, ask($owner, 'POST', "$url/rules", $body([$web(['headers' => [['name' => $name, 'value' => 'a']]])]))[0]);
    }
    is('a value with a new line', 422, ask($owner, 'POST', "$url/rules", $body([$web(['headers' => [['name' => 'X-A', 'value' => "a\r\nB: c"]]])]))[0]);
    foreach (['https://127.0.0.1/', 'https://localhost/', 'http://10.0.0.1/', 'https://[::1]/', 'https://169.254.169.254/', 'https://database/', 'file:///etc/passwd'] as $at) {
        [$status, $said] = ask($owner, 'POST', "$url/rules", $body([$web(['url' => $at])]));
        if ($status === 201) {
            $run = null;
            $held(function () use (&$run, $said, $owner, $url): void {
                [, $began] = ask($owner, 'POST', "$url/rules/{$said['id']}/run");
                (new Work($began['id'], 0))->handle(app(Steps::class));
                $run = Run::query()->findOrFail($began['id']);
            });
            is("own network $at", 'failed', $run->status);
        } else {
            is("own network $at", 422, $status);
        }
    }
    is('try again only where it is safe', [422, 422, 422, 201], array_map(fn (array $step): int => ask($owner, 'POST', "$url/rules", $body([$step + ['again' => ['times' => 2, 'seconds' => 30]]]))[0], [$say, $web(['method' => 'POST']), $write('x', 'y', 'add'), $web([])]));
    $run = $go([$write('sub/again.txt', more: ['again' => ['times' => 2, 'seconds' => 30]]), $write('b.txt')]);
    is('nothing to try again', [0, 'done'], [$run->log[0]['tries'] ?? 0, $run->status]);
    $again = $go([$web(['url' => 'https://example.com:444/', 'again' => ['times' => 1, 'seconds' => 30], 'go_on' => true]), $write('after.txt')]);
    is('a step that cannot work is tried again and then left', ['failed', 1, 'done'], [$again->log[0]['status'] ?? null, $again->log[0]['tries'] ?? null, $again->log[1]['status'] ?? null]);

    // Fifty steps
    is('fifty steps', 201, ask($owner, 'POST', "$url/rules", $body(array_fill(0, 50, $say)))[0]);
    is('not fifty-one', [422, 'steps'], (fn (array $r): array => [$r[0], preg_replace('/_.*/', '', (string) ($r[1]['stop'] ?? ''))])(ask($owner, 'POST', "$url/rules", $body(array_fill(0, 51, $say)))));
    Rule::query()->where('server_id', $a->id)->whereNull('ready_id')->delete();

    // Rights
    $base = ['websocket.connect', 'ext.automation.view', 'ext.automation.manage', 'ext.automation.run'];
    Subuser::query()->forceCreate(['user_id' => $helper->id, 'server_id' => $a->id, 'permissions' => [...$base, 'control.console']]);
    Subuser::query()->forceCreate(['user_id' => $viewer->id, 'server_id' => $a->id, 'permissions' => ['websocket.connect', 'ext.automation.view']]);
    is('a helper without file rights cannot write', [403, 'rights'], (fn (array $r): array => [$r[0], $r[1]['stop'] ?? null])(ask($helper, 'POST', "$url/rules", $body([$write('x.txt')]))));
    is('nor take a ready rule that writes', 403, (function () use ($helper, $url, $first, $a): int {
        Rule::query()->where('server_id', $a->id)->delete();

        return ask($helper, 'POST', "$url/ready/$first", ['version' => Ready::query()->find($first)?->version])[0];
    })());
    is('nor ask for a file in a condition', 403, ask($helper, 'POST', "$url/rules", $body([$say], only: ['conditions' => [['type' => 'file', 'path' => 'x', 'is' => 'there']]] + ['match' => 'all', 'check' => [['type' => 'file', 'path' => 'x', 'is' => 'there']]]))[0]);
    foreach ([['PUT', '/rules/1/pause'], ['PUT', '/rules/1/ready'], ['POST', "/ready/$first"], ['GET', '/newer?of=build'], ['PUT', '/stay'], ['GET', '/servers'], ['POST', '/rules/1/copy']] as [$method, $path]) {
        is("viewer: $method $path", 403, ask($viewer, $method, $url.$path)[0]);
        is("stranger: $method $path", true, in_array(ask($stranger, $method, $url.$path)[0], [403, 404], true));
    }

    // Taking, an offer, keeping
    [$status, $said] = ask($owner, 'POST', "$url/ready/$first", ['version' => Ready::query()->find($first)?->version]);
    $took = (int) ($said['id'] ?? 0);
    is('take', [201, 1, false, $owner->id], [$status, $said['ready']['version'] ?? null, $said['given'] ?? null, Rule::query()->find($took)?->user()?->id]);
    is('not twice', [409, 'ready_have'], (fn (array $r): array => [$r[0], $r[1]['stop'] ?? null])(ask($owner, 'POST', "$url/ready/$first", ['version' => Ready::query()->find($first)?->version])));
    is('only words changed: no new version', 1, ask($admin, 'PUT', "$admins/ready/$first", $ready([$write('hello.txt')], ['fresh' => true, 'about' => 'Better words']))[1]['version'] ?? null);
    is('changed: version 2', [2, 1, 1], (fn (array $r): array => [$r['version'], $r['used'] > 0 ? 1 : 0, $r['older'] > 0 ? 1 : 0])(ask($admin, 'PUT', "$admins/ready/$first", $ready([$write('hello.txt', 'two')], ['fresh' => true]))[1]));
    is('the rule in use did not change', 'one', Rule::query()->find($took)->steps[0]['text']);
    is('an old look is refused', [409, 'ready_newer'], (fn (array $r): array => [$r[0], $r[1]['stop'] ?? null])(ask($owner, 'PUT', "$url/rules/$took/ready", ['version' => 1, 'take' => true])));
    is('take the new one', [200, 'two'], (fn (array $r): array => [$r[0], Rule::query()->find($took)->steps[0]['text']])(ask($owner, 'PUT', "$url/rules/$took/ready", ['version' => 2, 'take' => true])));
    ask($admin, 'PUT', "$admins/ready/$first", $ready([$write('hello.txt', 'three')], ['fresh' => true]));
    is('or keep mine', [200, 'two', 3, true], (fn (array $r): array => [$r[0], Rule::query()->find($took)->steps[0]['text'], $r[1]['ready']['version'] ?? null, $r[1]['ready']['own'] ?? null])(ask($owner, 'PUT', "$url/rules/$took/ready", ['version' => 3, 'take' => false])));
    is('who uses it', true, (ask($admin, 'GET', "$admins/ready/$first/servers")[1]['total'] ?? 0) >= 2);
    is('and that it is on', [true], array_unique(array_column(ask($admin, 'GET', "$admins/ready/$first/servers")[1]['servers'], 'on')));
    is('for another egg it is not offered', [], (function () use ($admin, $admins, $first, $ready, $write, $game, $owner, $url): array {
        $other = Egg::query()->whereKeyNot($game->id)->value('id');
        ask($admin, 'PUT', "$admins/ready/$first", $ready([$write('hello.txt', 'three')], ['eggs' => [$other], 'fresh' => true]));

        return array_values(array_filter(array_column(ask($owner, 'GET', $url)[1]['ready'], 'id'), fn (int $id): bool => $id === $first));
    })());

    // Pause
    $until1 = now()->addHours(3)->toIso8601ZuluString();
    is('pause', [200, false, true], (fn (array $r): array => [$r[0], $r[1]['on'] ?? null, ($r[1]['paused'] ?? null) !== null])(ask($owner, 'PUT', "$url/rules/$took/pause", ['until' => $until1])));
    foreach (['yesterday', '2020-01-01T00:00:00Z', now()->addYears(3)->toIso8601ZuluString(), '', 5, null] as $wrongs) {
        is('pause until '.json_encode($wrongs), 422, ask($owner, 'PUT', "$url/rules/$took/pause", ['until' => $wrongs])[0]);
    }
    Rule::query()->whereKey($took)->update(['paused_until' => now()->subMinute()]);
    is('over: on again, for the same person', [true, null, $owner->id], (function () use ($took, $until): array {
        $until(fn (): bool => (bool) Rule::query()->find($took)->on, 90);
        $rule = Rule::query()->find($took);

        return [$rule->on, $rule->paused_until, $rule->user()?->id];
    })());

    // Copies to other servers
    $spread = (int) ask($owner, 'POST', "$url/rules", $body([$say], name: 'next copy'))[1]['id'];
    $caller = (int) ask($owner, 'POST', "$url/rules", $body([['type' => 'rule', 'rule' => $spread]], name: 'next caller'))[1]['id'];
    is('where to', [$b->uuidShort], array_column(ask($owner, 'GET', "$url/servers")[1]['servers'], 'id'));
    is('a helper sees no other servers', [], ask($helper, 'GET', "$url/servers")[1]['servers']);
    [$status, $said] = ask($owner, 'POST', "$url/rules/$caller/copy", ['servers' => [$b->uuidShort, 'deadbeef'], 'on' => true]);
    is('a rule and what it runs', [200, 2, 'no_server'], [$status, $said['servers'][0]['count'] ?? null, $said['servers'][1]['stop'] ?? null]);
    $there = Rule::query()->where('server_id', $b->id)->where('name', 'next caller')->first();
    is('it runs the one over there', Rule::query()->where('server_id', $b->id)->where('name', 'next copy')->value('id'), $there?->steps[0]['rule']);
    is('a helper copies to a server that is not theirs', 'no_server', ask($helper, 'POST', "$url/rules/$spread/copy", ['servers' => [$b->uuidShort], 'on' => true])[1]['servers'][0]['stop'] ?? null);
    is('fifty-one servers', 422, ask($owner, 'POST', "$url/rules/$spread/copy", ['servers' => array_map(fn (int $n): string => sprintf('%08x', $n), range(1, 51)), 'on' => true])[0]);

    // Updates of a game from Steam: a real question to the real list
    $steam = $game->replicate();
    $steam->forceFill(['uuid' => (string) Str::uuid(), 'name' => 'Automation next egg'])->save();
    $variable = EggVariable::query()->forceCreate(['egg_id' => $steam->id, 'name' => 'App', 'description' => '', 'env_variable' => 'SRCDS_APPID', 'default_value' => '896660', 'user_viewable' => true, 'user_editable' => false, 'rules' => 'required|numeric']);
    ServerVariable::query()->forceCreate(['server_id' => $b->id, 'variable_id' => $variable->id, 'variable_value' => '896660']);
    $b->forceFill(['egg_id' => $steam->id])->save();
    $b = $b->fresh();
    is('known as a game of Steam', 'steam', Newer::way($b));
    is('nothing installed', ['why' => 'no_version'], Newer::asked($b, 'build'));
    $manifest = fn (string $build): string => "\"AppState\"\n{\n\t\"appid\"\t\t\"896660\"\n\t\"buildid\"\t\t\"$build\"\n}\n";
    Daemon::server($b)->files()->putContent('/steamapps/appmanifest_896660.acf', $manifest('1'));
    $seen = Newer::asked($b, 'build');
    is('an old build', [true, '1'], [$seen['old'] ?? null, $seen['now'] ?? null]);
    echo 'Steam says ', $seen['said'] ?? json_encode($seen), "\n";
    $burl = "/api/client/servers/$b->uuid/extensions/automation";
    is('only tell takes no other step', [422, 'only_tell'], (fn (array $r): array => [$r[0], $r[1]['stop'] ?? null])(ask($owner, 'POST', "$burl/rules", $body([$write('x')], ['type' => 'update', 'of' => 'build', 'tell' => true]))));
    $on = (int) ask($owner, 'POST', "$burl/rules", $body([$write('update.txt', '{time}')], ['type' => 'update', 'of' => 'build', 'tell' => false], name: 'next update'))[1]['id'];
    $held(function () use ($on): void {
        Newer::look(microtime(true) + 20);
        is('it starts for the new build', 1, Run::query()->where('rule_id', $on)->count());
        Watched::query()->update(['newer_at' => null]);
        Run::query()->where('rule_id', $on)->update(['status' => 'done']);
        Newer::look(microtime(true) + 20);
        is('and not again for the same', 1, Run::query()->where('rule_id', $on)->count());
    });
    is('the run names both', ['1', $seen['said'] ?? '?'], (fn (Run $run): array => [$run->why['before'] ?? null, $run->why['version'] ?? null])(Run::query()->where('rule_id', $on)->firstOrFail()));
    Daemon::server($b)->files()->putContent('/steamapps/appmanifest_896660.acf', $manifest((string) ($seen['said'] ?? '2')));
    is('installed: nothing new', false, Newer::asked($b, 'build')['old'] ?? null);
    is('the job is one of its kind', true, new Fetching instanceof Illuminate\Contracts\Queue\ShouldBeUnique && new Resting instanceof Illuminate\Contracts\Queue\ShouldBeUnique);

    // Servers nobody uses
    ActivityLog::query()->whereHas('subjects', fn ($query) => $query->where('subject_type', $a->getMorphClass())->whereIn('subject_id', [$a->id, $b->id]))->update(['timestamp' => now()->subHour()]);
    Rule::query()->whereIn('server_id', [$a->id, $b->id])->delete();
    Run::query()->whereIn('server_id', [$a->id, $b->id])->delete();
    $state = fn (Server $server): string => (string) (json_decode((string) json_encode(Daemon::server($server)->details()), true)['state'] ?? '');
    Daemon::server($a)->power('start');
    is('it runs', true, $until(fn (): bool => $state($a) === 'running', 60));
    // The pretended game begins with people on it, and those keep it on.
    is('nobody plays', true, $until(function () use ($a): bool {
        foreach (['Alma', 'Benno', 'Cleo', 'Dario', 'Efe'] as $name) {
            app(Pterodactyl\Contracts\Servers\SendsServerCommands::class)->send($a, "leave $name");
        }

        return ! (Count::players($a, $a->user) > 0);
    }, 60));
    $rest = fn (array $more = []): array => $more + ['name' => 'next test rest', 'mode' => 'stop', 'eggs' => [$game->id], 'nodes' => null, 'minutes' => 15, 'cpu' => 60, 'net' => 500, 'warn' => 5, 'say' => 'say stops in {minutes}', 'mail' => false, 'stay' => 2];
    is('warn longer than the time', [422, 'warn'], (fn (array $r): array => [$r[0], $r[1]['stop'] ?? null])(ask($admin, 'POST', "$admins/rests", $rest(['warn' => 15]))));
    is('a line with a line break', 422, ask($admin, 'POST', "$admins/rests", $rest(['say' => "a\nstop"]))[0]);
    [$status, $said] = ask($admin, 'POST', "$admins/rests", $rest());
    is('a rule for servers nobody uses', 201, $status);
    $id = (int) $said['id'];
    // The planner of the panel looks each minute as well. Its work is held still here, so that the test alone moves the time.
    $planner = Cache::lock('laravel_unique_job:'.Resting::class.':', 600);
    is('the planner waits', true, $until(fn (): bool => $planner->get(), 90));
    $quiet = fn (): ?Quiet => Quiet::query()->find($a->id);
    // What was done here a moment ago counts as somebody at work.
    $calm = fn () => ActivityLog::query()->whereHas('subjects', fn ($query) => $query->where('subject_id', $a->id)->where('subject_type', $a->getMorphClass()))->update(['timestamp' => now()->subHour()]);
    $look = function (): void {
        // The difference of two looks needs time between them.
        usleep(1_200_000);
        Rests::look(microtime(true) + 20);
    };
    is('it is seen', true, $until(function () use ($look, $quiet): bool {
        $look();

        return $quiet()?->since !== null;
    }, 100));
    is('the page says so', [15, null, true], (fn (array $r): array => [$r['minutes'] ?? null, $r['at'] ?? null, $r['may'] ?? null])(ask($owner, 'GET', $url)[1]['rest'] ?? []));
    // Somebody does something: used again
    ActivityLog::query()->forceCreate(['batch' => null, 'event' => 'server:console.command', 'ip' => '127.0.0.1', 'actor_type' => $owner->getMorphClass(), 'actor_id' => $owner->id, 'properties' => '{}', 'timestamp' => now()])->subjects()->create(['subject_type' => $a->getMorphClass(), 'subject_id' => $a->id]);
    Quiet::query()->whereKey($a->id)->update(['since' => time() - 660]);
    $look();
    is('somebody is at work: no warning', [null, 'busy'], [$quiet()?->warned, $quiet()?->note]);
    $calm();
    $look();
    Quiet::query()->whereKey($a->id)->update(['since' => time() - 660]);
    $look();
    is('warned', true, $quiet()?->warned !== null);
    is('in the console', true, $until(fn (): bool => str_contains((string) $read('/logs/latest.log'), 'stops in 5'), 15));
    is('the page says when', true, (ask($owner, 'GET', $url)[1]['rest']['at'] ?? null) !== null);
    is('it still runs', 'running', $state($a));
    is('a helper without the right to start cannot keep it on', 403, ask($helper, 'PUT', "$url/stay", ['hours' => 2])[0]);
    is('not longer than the rule lets', [422, 'stay_long'], (fn (array $r): array => [$r[0], $r[1]['stop'] ?? null])(ask($owner, 'PUT', "$url/stay", ['hours' => 49])));
    [$status, $said] = ask($owner, 'PUT', "$url/stay", ['hours' => 2]);
    is('stay on', [200, true, null], [$status, ($said['rest']['stay'] ?? 0) > time() + 7000, $said['rest']['at'] ?? null]);
    Quiet::query()->whereKey($a->id)->update(['since' => time() - 5000]);
    $look();
    is('and it stays', ['running', null], [$state($a), $quiet()?->warned]);
    ask($owner, 'PUT', "$url/stay", ['hours' => null]);
    $calm();
    $look();
    Quiet::query()->whereKey($a->id)->update(['since' => time() - 905, 'warned' => time() - 305]);
    $look();
    is('stopped', true, $until(fn (): bool => $state($a) === 'offline', 60));
    is('written down once', 1, Sleep::query()->where('server_id', $a->id)->where('real', true)->count());
    is('who uses it now', ['total' => 1], array_intersect_key(ask($admin, 'GET', "$admins/rests/$id/servers")[1], ['total' => 1]));
    Sleep::query()->where('server_id', $a->id)->update(['began' => time() - 7200]);
    $saved = collect(ask($admin, 'GET', $admins)[1]['rests'])->firstWhere('id', $id)['saved'];
    is('two hours saved', [1, true], [$saved['stops'], abs($saved['hours'] - 2) < 0.1]);
    Daemon::server($a)->power('start');
    $until(fn (): bool => $state($a) === 'running', 60);
    $look();
    is('it runs again: the count ends', true, Sleep::query()->where('server_id', $a->id)->value('ended') !== null);
    // Three times in a day and somebody always starts it again
    foreach ([1, 2] as $n) {
        Sleep::query()->create(['server_id' => $a->id, 'rest_id' => $id, 'real' => true, 'memory' => 1, 'began' => time() - 3600 * $n, 'ended' => time() - 3000 * $n]);
    }
    $calm();
    $look();
    Quiet::query()->whereKey($a->id)->update(['since' => time() - 1000, 'warned' => time() - 400]);
    $look();
    is('then it is left alone', ['running', 'often'], [$state($a), $quiet()?->note]);
    ask($admin, 'PUT', "$admins/rests/$id", $rest(['mode' => 'look']));
    $calm();
    Sleep::query()->where('server_id', $a->id)->delete();
    Quiet::query()->whereKey($a->id)->update(['since' => time() - 1000]);
    $look();
    is('only looking: nothing is stopped, but counted', ['running', false], [$state($a), Sleep::query()->where('server_id', $a->id)->value('real')]);
    is('people of the server see nothing of that', null, ask($owner, 'GET', $url)[1]['rest']);
    $planner->release();
    is('deleted', 204, ask($admin, 'DELETE', "$admins/rests/$id")[0]);

    // Two at once take the same ready rule
    ask($admin, 'PUT', "$admins/ready/$first", $ready([$write('hello.txt', 'three')]));
    Rule::query()->where('server_id', $a->id)->delete();
    is('deleted: people keep theirs', [204, 1, null], (function () use ($admin, $admins, $first, $owner, $url, $a): array {
        ask($owner, 'POST', "$url/ready/$first", ['version' => Ready::query()->find($first)?->version]);
        $code = ask($admin, 'DELETE', "$admins/ready/$first")[0];

        return [$code, Rule::query()->where('server_id', $a->id)->count(), Rule::query()->where('server_id', $a->id)->first()?->ready_id];
    })());
} finally {
    Ready::query()->whereKey($others)->update(['fresh' => true]);
    $clean();
}
done();
