<?php

declare(strict_types=1);

namespace Automation;

use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Node as PanelNode;
use Pterodactyl\Models\Server;

/** For which servers something of the panel's owner is: some eggs, some nodes, or all. Null is all. */
final class Scope
{
    /** @param list<int>|null $eggs @param list<int>|null $nodes */
    public static function fits(?array $eggs, ?array $nodes, Server $server): bool
    {
        return ($eggs === null || in_array($server->egg_id, $eggs, true)) && ($nodes === null || in_array($server->node_id, $nodes, true));
    }

    /** @param class-string<Egg|PanelNode> $of @return list<int>|null */
    public static function read(mixed $in, string $of): ?array
    {
        if ($in === null) {
            return null;
        }
        throw_unless(is_array($in) && array_is_list($in) && $in !== [] && count($in) <= 500 && array_all($in, fn (mixed $one): bool => is_int($one)), new Refused('scope'));
        $there = $of::query()->whereIn('id', $in)->orderBy('id')->pluck('id')->all();
        throw_if($there === [], new Refused('scope'));

        return $there;
    }
}
