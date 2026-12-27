<?php

declare(strict_types=1);

namespace Automation;

use Illuminate\Database\Eloquent\Model;

/**
 * What was last measured of a server that a rule of the panel's owner watches. Times are seconds since 1970.
 *
 * @property int $server_id
 * @property int|null $rest_id
 * @property int $seen
 * @property int $bytes
 * @property int $cpu
 * @property int|null $net bytes a second
 * @property int|null $since
 * @property int|null $loud
 * @property int|null $warned
 * @property int|null $stay somebody wants it to stay on until then
 * @property string|null $stay_by
 * @property string|null $note why it was not stopped
 */
final class Quiet extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'automation_quiet';

    protected $primaryKey = 'server_id';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['rest_id' => 'integer', 'seen' => 'integer', 'bytes' => 'integer', 'cpu' => 'integer', 'net' => 'integer', 'since' => 'integer', 'loud' => 'integer', 'warned' => 'integer', 'stay' => 'integer'];
    }
}
