<?php

declare(strict_types=1);

namespace Automation;

/**
 * Is a server used, when nobody can say how many play? Two numbers of the node tell: how much of the processor it takes, and how many bytes went
 * over its network since the last look. A server without players answers the lists of the game now and then and computes a little; both stay low.
 */
final class Calm
{
    /** Seconds between two looks from which on nobody knows what happened in between. */
    private const int BLIND = 200;

    /** One loud minute is forgiven: a save of the world, a scan of the list of servers. A second one so soon after it is use. */
    private const int AGAIN = 300;

    /**
     * What is known now. "since" is there while the server is quiet, "net" are bytes a second.
     *
     * @param  array{seen?: int|null, bytes?: int|null, since?: int|null, loud?: int|null}  $was
     * @param  array{state: string, uptime: int, cpu: float, bytes: int}  $now  uptime in milliseconds
     * @param  int  $net  most KB in a second
     * @return array{seen: int, bytes: int, net: int|null, since: int|null, loud: int|null}
     */
    public static function look(array $was, array $now, int $time, int $cpu, int $net): array
    {
        $new = ['seen' => $time, 'bytes' => $now['bytes'], 'net' => null, 'since' => null, 'loud' => null];
        $seen = $was['seen'] ?? null;
        // The first look, one after a long while, or a server that began anew in between, whoever did that: nothing to compare with. A node that counts
        // no traffic at all, as with the network of the machine itself, says nothing about who is there.
        if ($now['state'] !== 'running' || $seen === null || $seen >= $time || $time - $seen > self::BLIND || $now['bytes'] < ($was['bytes'] ?? 0) || $now['bytes'] === 0 || $now['uptime'] < ($time - $seen) * 1000) {
            return $new;
        }
        $new['net'] = intdiv($now['bytes'] - ($was['bytes'] ?? 0), $time - $seen);
        $new['loud'] = $was['loud'] ?? null;
        if ($now['cpu'] <= $cpu && $new['net'] <= $net * 1024) {
            $new['since'] = $was['since'] ?? $seen;

            return $new;
        }
        $new['since'] = $new['loud'] !== null && $time - $new['loud'] <= self::AGAIN ? null : ($was['since'] ?? null);
        $new['loud'] = $time;

        return $new;
    }
}
