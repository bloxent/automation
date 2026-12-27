<?php

declare(strict_types=1);

namespace Automation;

use Illuminate\Database\Eloquent\Model;
use Pterodactyl\Models\Server;

/**
 * A rule of the panel's owner for servers nobody uses.
 *
 * @property int $id
 * @property string $name
 * @property string $mode look: only watch and count; stop; off: servers it is for are left alone, whatever a wider rule says
 * @property list<int>|null $eggs
 * @property list<int>|null $nodes
 * @property int $minutes quiet for so long, the warning included
 * @property int $cpu most percent of the processor, one core is 100
 * @property int $net most KB a second, in and out together
 * @property int $warn minutes between the warning and the stop
 * @property string|null $say a line for the console with the warning
 * @property bool $mail the owner of the server gets a mail with the warning
 * @property int $stay for how many days at most somebody may keep it on; 0: not at all
 */
final class Rest extends Model
{
    public const array MODES = ['look', 'stop', 'off'];

    protected $table = 'automation_rests';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['eggs' => 'array', 'nodes' => 'array', 'minutes' => 'integer', 'cpu' => 'integer', 'net' => 'integer', 'warn' => 'integer', 'mail' => 'boolean', 'stay' => 'integer'];
    }

    /**
     * The one that counts for a server: whoever names its egg and its node knows best, then its egg, then its node. Of two alike the newer.
     *
     * @param iterable<self> $all
     */
    public static function of(iterable $all, Server $server): ?self
    {
        $best = null;
        foreach ($all as $one) {
            if (Scope::fits($one->eggs, $one->nodes, $server) && ($best === null || [$one->close(), $one->id] > [$best->close(), $best->id])) {
                $best = $one;
            }
        }

        return $best;
    }

    private function close(): int
    {
        return ($this->eggs === null ? 0 : 2) + ($this->nodes === null ? 0 : 1);
    }

    /** @return array<string, mixed> */
    public function shown(): array
    {
        return $this->only(['id', 'name', 'mode', 'eggs', 'nodes', 'minutes', 'cpu', 'net', 'warn', 'say', 'mail', 'stay']);
    }

    /** @param array<array-key, mixed> $in */
    public function read(array $in): self
    {
        $minutes = Shape::number($in['minutes'] ?? null, 10, 1440, 'minutes');
        $say = is_string($in['say'] ?? null) ? trim($in['say']) : '';
        throw_if(mb_strlen($say) > 300 || preg_match('/[\x00-\x1f\x7f]/', $say) === 1, new Refused('command'));

        return $this->fill([
            'name' => Shape::name($in['name'] ?? null),
            'mode' => Shape::one($in['mode'] ?? null, self::MODES, 'how'),
            'eggs' => Scope::read($in['eggs'] ?? null, \Pterodactyl\Models\Egg::class),
            'nodes' => Scope::read($in['nodes'] ?? null, \Pterodactyl\Models\Node::class),
            'minutes' => $minutes,
            'cpu' => Shape::number($in['cpu'] ?? null, 1, 1000, 'over'),
            'net' => Shape::number($in['net'] ?? null, 1, 10_000, 'net'),
            'warn' => Shape::number($in['warn'] ?? null, 0, $minutes - 5, 'warn'),
            'say' => $say === '' ? null : $say,
            'mail' => ($in['mail'] ?? false) === true,
            'stay' => Shape::number($in['stay'] ?? null, 0, 30, 'stay'),
        ]);
    }
}
