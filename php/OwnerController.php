<?php

declare(strict_types=1);

namespace Automation;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Node as PanelNode;
use Pterodactyl\Models\Server;

/** For the owner of the panel: the panel lets only administrators through to /api/admin/extensions/automation. */
final class OwnerController
{
    /** Rules for idle servers a panel may have. */
    private const int RESTS = 100;

    private const int PAGE = 25;

    public function index(): JsonResponse
    {
        $counts = Ready::counts();
        $saved = Rests::saved();
        $quiet = Quiet::query()->toBase()->whereNotNull('rest_id')->groupBy('rest_id')->selectRaw('rest_id, count(*) as watched, sum(since is not null) as quiet, sum(stay is not null and stay > ?) as stay', [time()])->get()->keyBy('rest_id');

        return new JsonResponse([
            'ready' => Ready::query()->orderBy('id')->get()->map(fn (Ready $one): array => $this->ready($one, $counts))->all(),
            'rests' => Rest::query()->orderBy('id')->get()->map(fn (Rest $one): array => $this->rest($one, $saved, $quiet->get($one->id)))->all(),
            'eggs' => Egg::query()->with('tags')->orderBy('name')->get(['id', 'name'])->map(fn (Egg $egg): array => ['id' => $egg->id, 'name' => $egg->name, 'of' => $egg->tags->pluck('name')->join(', ')])->all(),
            'nodes' => PanelNode::query()->orderBy('name')->get(['id', 'name'])->map(fn (PanelNode $node): array => ['id' => $node->id, 'name' => $node->name])->all(),
            'limits' => Limits::common() + ['rules' => Limits::rules(), 'planned' => false, 'withheld' => []],
            'steam' => true, 'versions' => Versioned::there() === 'yes', 'days' => Rests::DAYS,
        ]);
    }

    public function show(int $ready): JsonResponse
    {
        $one = Ready::query()->findOrFail($ready);

        return new JsonResponse(['steps' => $one->steps] + $this->ready($one, []));
    }

    public function store(Request $request): JsonResponse
    {
        throw_if(Ready::query()->count() >= Ready::MOST, new Refused('full', 409, ['count' => Ready::MOST]));

        return $this->save($request, new Ready, 201);
    }

    public function update(Request $request, int $ready): JsonResponse
    {
        return $this->save($request, Ready::query()->findOrFail($ready), 200);
    }

    private function save(Request $request, Ready $one, int $status): JsonResponse
    {
        $one->read(Shape::whole($request->only(['name', 'about', 'when', 'only', 'steps', 'eggs', 'nodes', 'on', 'fresh']), json_decode($request->getContent(), true)));
        $one->save();

        return new JsonResponse($this->ready($one, Ready::counts()), $status);
    }

    /** Whoever uses it keeps their rule: it is theirs. */
    public function destroy(int $ready): JsonResponse
    {
        Ready::query()->findOrFail($ready)->delete();
        Rule::query()->toBase()->where('ready_id', $ready)->update(['ready_id' => null, 'ready_version' => 0, 'ready_own' => false]);

        return new JsonResponse(status: 204);
    }

    public function used(Request $request, int $ready): JsonResponse
    {
        $one = Ready::query()->findOrFail($ready);
        $page = Rule::query()->toBase()->join('servers', 'servers.id', '=', 'automation_rules.server_id')->join('users', 'users.id', '=', 'servers.owner_id')->where('ready_id', $one->id)
            ->orderBy('servers.name')->orderBy('automation_rules.id')->select(['servers.id', 'servers.name', 'servers.uuidShort', 'users.username', 'ready_version', 'ready_own', 'given', 'on', 'plus_on'])->paginate(self::PAGE);

        return new JsonResponse(['total' => $page->total(), 'pages' => $page->lastPage(), 'servers' => array_map(fn (object $row): array => ['id' => $row->id, 'name' => $row->name, 'short' => $row->uuidShort, 'owner' => $row->username,
            'older' => $row->ready_version < $one->version, 'own' => (bool) $row->ready_own, 'given' => (bool) $row->given, 'on' => $row->on || $row->plus_on], $page->items())]);
    }

    /** The next five times, for the form. */
    public function times(Request $request): JsonResponse
    {
        $at = Shape::at((array) $request->input('at'));

        return new JsonResponse(['times' => array_map(fn (\DateTimeImmutable $one): string => $one->format(DATE_ATOM), Times::several($at, now()->toImmutable(), 5))]);
    }

    public function storeRest(Request $request): JsonResponse
    {
        throw_if(Rest::query()->count() >= self::RESTS, new Refused('full', 409, ['count' => self::RESTS]));

        return $this->saveRest($request, new Rest, 201);
    }

    public function updateRest(Request $request, int $rest): JsonResponse
    {
        return $this->saveRest($request, Rest::query()->findOrFail($rest), 200);
    }

    private function saveRest(Request $request, Rest $one, int $status): JsonResponse
    {
        $one->read($request->all())->save();
        // Who was warned was told another time than the one that counts now.
        if ($one->mode !== 'stop' || $one->wasChanged(['minutes', 'warn'])) {
            Quiet::query()->where('rest_id', $one->id)->update(['warned' => null]);
        }

        return new JsonResponse($this->rest($one, Rests::saved(), null), $status);
    }

    public function destroyRest(int $rest): JsonResponse
    {
        Rest::query()->findOrFail($rest)->delete();
        Quiet::query()->where('rest_id', $rest)->update(['rest_id' => null, 'since' => null, 'warned' => null]);
        // What only would have been is of no use without the rule. A real stop ends when the server runs again.
        Sleep::query()->where('rest_id', $rest)->where('real', false)->delete();

        return new JsonResponse(status: 204);
    }

    /** The servers a rule watches, the longest quiet first, and those it stopped that are still off. */
    public function watched(Request $request, int $rest): JsonResponse
    {
        Rest::query()->findOrFail($rest);
        $page = Server::query()->toBase()->join('users', 'users.id', '=', 'servers.owner_id')
            ->leftJoin('automation_quiet', fn ($join) => $join->on('automation_quiet.server_id', '=', 'servers.id')->where('rest_id', $rest))
            ->leftJoin('automation_sleeps', fn ($join) => $join->on('automation_sleeps.server_id', '=', 'servers.id')->where('automation_sleeps.rest_id', $rest)->where('real', true)->whereNull('ended'))
            ->where(fn ($query) => $query->whereNotNull('automation_quiet.server_id')->orWhereNotNull('automation_sleeps.id'))
            ->orderByRaw('automation_sleeps.began is null')->orderByRaw('since is null')->orderBy('since')->orderBy('servers.id')
            ->select(['servers.id', 'servers.name', 'servers.uuidShort', 'users.username', 'automation_quiet.cpu', 'net', 'since', 'warned', 'stay', 'note', 'began'])->paginate(self::PAGE);

        return new JsonResponse(['total' => $page->total(), 'pages' => $page->lastPage(), 'servers' => array_map(fn (object $row): array => ['id' => $row->id, 'name' => $row->name, 'short' => $row->uuidShort, 'owner' => $row->username,
            'cpu' => $row->cpu, 'net' => $row->net, 'since' => $row->since, 'warned' => $row->warned !== null, 'stay' => $row->stay !== null && $row->stay > time() ? $row->stay : null, 'note' => $row->note, 'off' => $row->began], $page->items())]);
    }

    /** @param array<int, array<string, int>> $counts @return array<string, mixed> */
    private function ready(Ready $one, array $counts): array
    {
        return $one->shown(false) + $one->only(['eggs', 'nodes', 'on', 'fresh']) + ($counts[$one->id] ?? ['used' => 0, 'older' => 0, 'own' => 0]);
    }

    /** @param array<int, array<string, mixed>> $saved @return array<string, mixed> */
    private function rest(Rest $one, array $saved, ?object $quiet): array
    {
        $none = ['stops' => 0, 'servers' => 0, 'hours' => 0, 'memory' => 0];

        return $one->shown() + ['saved' => $saved[$one->id] ?? $none + ['would' => $none], 'watched' => (int) ($quiet->watched ?? 0), 'quiet' => (int) ($quiet->quiet ?? 0), 'kept' => (int) ($quiet->stay ?? 0)];
    }
}
