<?php

declare(strict_types=1);

namespace Automation;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Pterodactyl\Models\Server;

/** A server was made: it gets the ready rules that are for new servers. Not while the server is being made, so that nothing here can stand in its way. */
final class Giving implements ShouldQueue
{
    use Dispatchable;

    public int $tries = 3;

    public int $timeout = 30;

    public string $queue = 'standard';

    /** It is there when the job begins, also when it was made inside a transaction. */
    public bool $afterCommit = true;

    public function __construct(private readonly int $server) {}

    public function handle(): void
    {
        $server = Server::query()->find($this->server);
        $server === null || Ready::give($server);
    }
}
