<?php

declare(strict_types=1);

namespace Automation;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/** The look at servers nobody uses, in the queue: it asks nodes. One at a time. */
final class Resting implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;

    public int $tries = 1;

    public int $timeout = 55;

    public int $uniqueFor = 120;

    public string $queue = 'standard';

    /** Seconds after which no new server is stopped and no game is asked; the next minute goes on. */
    private const int WORK = 25;

    public function handle(): void
    {
        Rests::look(microtime(true) + self::WORK);
    }
}
