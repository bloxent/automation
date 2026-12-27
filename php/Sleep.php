<?php

declare(strict_types=1);

namespace Automation;

use Illuminate\Database\Eloquent\Model;

/**
 * A server was stopped because nobody used it, or would have been ("real" is false while a rule only watches).
 *
 * @property int $id
 * @property int $server_id
 * @property int $rest_id
 * @property bool $real
 * @property int $memory bytes it held when it was stopped
 * @property int $began
 * @property int|null $ended
 */
final class Sleep extends Model
{
    public $timestamps = false;

    protected $table = 'automation_sleeps';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['rest_id' => 'integer', 'real' => 'boolean', 'memory' => 'integer', 'began' => 'integer', 'ended' => 'integer'];
    }
}
