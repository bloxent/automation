<?php

// Ten thousand servers under the rules for unused servers, on a stand-in node that answers for all of them, beside a node that never answers; ten
// thousand rules made from one ready rule; and two people who take the same ready rule at the same moment.
// docker exec <panel> php <here>/tests/many.php   (the extension has to be installed). All but the last part is rolled back, the queue is not used.
declare(strict_types=1);

use Automation\Newer;
use Automation\Quiet;
use Automation\Ready;
use Automation\Rest;
use Automation\Rests;
use Automation\Rule;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

require __DIR__.'/stand.php';

$admin = User::query()->where('root_admin', true)->orderBy('id')->firstOrFail();
$real = Server::query()->whereNull('status')->orderBy('id')->firstOrFail();
$admins = '/api/admin/extensions/automation';
$steps = [['type' => 'wait', 'seconds' => 5, 'go_on' => false]];
$words = ['name' => 'many test', 'about' => 'many test', 'when' => ['type' => 'hand'], 'only' => (object) [], 'steps' => $steps, 'on' => true, 'eggs' => null, 'nodes' => null, 'fresh' => false];

if (($argv[1] ?? '') === 'one') {
    time_sleep_until((float) $argv[2]);
    exit((string) ask(User::query()->findOrFail((int) $argv[3]), 'POST', $argv[4], ['version' => 1])[0]);
}

$most = 10_000;
/** Seconds, questions to the database and MB of one piece of work. @return array{float, int, float} */
$cost = function (Closure $do): array {
    gc_collect_cycles();
    DB::flushQueryLog();
    DB::enableQueryLog();
    memory_reset_peak_usage();
    [$from, $had] = [microtime(true), memory_get_usage()];
    $do();
    $said = [round(microtime(true) - $from, 2), count(DB::getQueryLog()), round((memory_get_peak_usage() - $had) / 1048576, 1)];
    DB::disableQueryLog();

    return $said;
};
$file = tempnam('/tmp', 'many');
$router = "$file.php";
file_put_contents($router, "<?php header('Content-Type: application/json'); readfile('$file');");
$stand = proc_open([PHP_BINARY, '-S', '127.0.0.1:47997', $router], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
$silence = stream_socket_server('tcp://127.0.0.1:47996');
$answer = function (int $bytes) use (&$uuids, $file): void {
    file_put_contents($file, json_encode(array_map(fn (string $uuid): array => ['state' => 'running', 'is_suspended' => false, 'utilization' => ['uptime' => 90_000_000, 'cpu_absolute' => 1.5, 'memory_bytes' => 1 << 30, 'disk_bytes' => 1, 'network' => ['rx_bytes' => $bytes, 'tx_bytes' => 0]], 'configuration' => ['uuid' => $uuid]], $uuids)));
};

DB::beginTransaction();
try {
    Bus::fake();
    Mail::fake();
    Rest::query()->delete();
    Quiet::query()->delete();
    $node = function (int $port) use ($real) {
        $node = $real->node->replicate();
        $node->forceFill(['uuid' => (string) Str::uuid(), 'daemon_token_id' => Str::random(16), 'name' => "many test $port", 'fqdn' => '127.0.0.1', 'scheme' => 'http', 'daemonListen' => $port, 'behind_proxy' => false])->save();

        return $node;
    };
    $many = $node(47997);
    $mute = $node(47996);
    $row = collect($real->getAttributes())->except(['id', 'uuid', 'uuidShort', 'external_id', 'allocation_id'])->all();
    $uuids = [];
    foreach (array_chunk(range(1, $most), 1000) as $some) {
        DB::table('allocations')->insert(array_map(fn (int $n): array => ['node_id' => $many->id, 'ip' => '127.0.0.2', 'port' => 20_000 + $n], $some));
        $places = DB::table('allocations')->where('node_id', $many->id)->whereBetween('port', [20_000 + $some[0], 20_000 + end($some)])->pluck('id')->all();
        DB::table('servers')->insert(array_map(function (int $place, int $n) use ($row, $many, &$uuids): array {
            $uuids[] = $uuid = (string) Str::uuid();

            return ['uuid' => $uuid, 'uuidShort' => sprintf('m%07d', $n), 'allocation_id' => $place, 'node_id' => $many->id, 'name' => "Many $n", 'status' => null] + $row;
        }, $places, $some));
    }
    $ids = DB::table('servers')->where('node_id', $many->id)->pluck('id')->all();

    // Unused servers
    [$status, $rest] = ask($admin, 'POST', "$admins/rests", ['name' => 'many test', 'mode' => 'look', 'eggs' => null, 'nodes' => [$many->id, $mute->id], 'minutes' => 60, 'cpu' => 10, 'net' => 5, 'warn' => 10, 'say' => null, 'mail' => false, 'stay' => 7]);
    is('the rule for unused servers', 201, $status);
    $answer(1000);
    usleep(500_000);
    $first = $cost(fn () => Rests::look(microtime(true) + 40));
    is('every server was measured, beside a silent node', $most, Quiet::query()->where('rest_id', $rest['id'])->count());
    echo "first look at $most servers: $first[0] s, $first[1] questions, $first[2] MB\n";
    Quiet::query()->update(['seen' => time() - 60]);
    $answer(2000);
    $second = $cost(fn () => Rests::look(microtime(true) + 40));
    is('and all are quiet', $most, Quiet::query()->whereNotNull('since')->count());
    echo "each further look: $second[0] s, $second[1] questions, $second[2] MB\n";
    is('a look takes less than half a minute', true, $second[0] < 30);
    is('and no question for each server', true, $second[1] < 120);
    is('and stays within the memory of the worker', true, $second[2] < 90);

    // The owner's page
    [, $ready] = ask($admin, 'POST', "$admins/ready", $words);
    $model = Ready::query()->findOrFail($ready['id']);
    foreach (array_chunk($ids, 1000) as $some) {
        DB::table('automation_rules')->insert(array_map(fn (int $id): array => ['server_id' => $id, 'name' => 'many test', 'on' => true, 'kind' => 'hand', 'starts' => '{"type":"hand"}', 'only' => '{}', 'steps' => encrypt(json_encode($model->steps), false), 'memory' => '{}',
            'user_id' => $admin->id, 'user_name' => $admin->username, 'ready_id' => $model->id, 'ready_version' => 1, 'created_at' => now(), 'updated_at' => now()], $some));
    }
    foreach (['the page' => $admins, 'who uses it' => "$admins/ready/$model->id/servers", 'servers under the rule' => "$admins/rests/{$rest['id']}/servers"] as $what => $url) {
        $got = null;
        $said = $cost(function () use ($admin, $url, &$got): void { $got = ask($admin, 'GET', $url); });
        is("$what answers", 200, $got[0]);
        is("$what is quick", true, $said[0] < 1.5 && $said[1] < 40);
        echo "$what with $most: $said[0] s, $said[1] questions, ".round(strlen((string) json_encode($got[1])) / 1024)." KB\n";
    }
    is('and counts right', $most, collect(ask($admin, 'GET', $admins)[1]['ready'])->firstWhere('id', $model->id)['used'] ?? null);

    // Rules that wait for an update, on servers of the silent node and of one whose files nobody can read: it ends in time.
    Rule::query()->delete();
    foreach (array_slice($ids, 0, 300) as $id) {
        Rule::query()->forceCreate(['server_id' => $id, 'name' => 'many test', 'on' => true, 'kind' => 'update', 'starts' => ['type' => 'update', 'of' => 'build', 'tell' => true], 'only' => [], 'steps' => $steps, 'user_id' => $admin->id, 'user_name' => 'many']);
    }
    DB::table('servers')->whereIn('id', array_slice($ids, 0, 299))->update(['node_id' => $mute->id]);
    $uuids = array_slice($uuids, 299);
    $answer(3000);
    cache()->forget("automation:silent:$mute->id");
    $said = $cost(fn () => Newer::look(microtime(true) + 20));
    is('looking for updates ends in time with a silent node', true, $said[0] < 25);
    is('and the server of the healthy node, last in the line, was looked at', [$ids[299]], Automation\Watched::query()->whereIn('server_id', $ids)->whereNotNull('newer_at')->pluck('server_id')->all());
    echo "updates for 299 servers of a silent node and one of a healthy one, 20 s allowed: $said[0] s\n";
} finally {
    DB::rollBack();
    proc_terminate($stand);
    @unlink($file);
    @unlink($router);
}

// Two at the same moment, for real
[, $ready] = ask($admin, 'POST', "$admins/ready", $words);
try {
    $url = "/api/client/servers/$real->uuid/extensions/automation/ready/{$ready['id']}";
    $got = twice(__FILE__, [$admin->id, $url]);
    sort($got);
    is('two take the same ready rule at once: one gets it', ['201', '409'], $got);
    is('and it is there once', 1, Rule::query()->where('ready_id', $ready['id'])->count());
} finally {
    Rule::query()->where('ready_id', $ready['id'])->delete();
    ask($admin, 'DELETE', "$admins/ready/{$ready['id']}");
}
done();
