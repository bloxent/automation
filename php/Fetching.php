<?php

declare(strict_types=1);

namespace Automation;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/** The look for updates of games, in the queue: it asks nodes and the outside. One at a time. */
final class Fetching implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;

    public int $tries = 1;

    public int $timeout = 55;

    public int $uniqueFor = 120;

    public string $queue = 'standard';

    private const int WORK = 25;

    public function handle(): void
    {
        Newer::look(microtime(true) + self::WORK);
    }
}
