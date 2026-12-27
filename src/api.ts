import { createContext, useContext } from 'react';
import { http, httpErrorToHuman, useCurrentServer, type useExtensionTranslation } from '@pterodactyl/sdk';

export type Zone = { zone: string };
export type At = Zone &
    (
        | { kind: 'daily'; times: string[] }
        | { kind: 'weekly'; days: number[]; times: string[] }
        | { kind: 'monthly'; day: number; times: string[] }
        | { kind: 'minutes'; every: number }
        | { kind: 'hours'; every: number; minute: number }
        | { kind: 'cron'; cron: string }
    );
export type Measure = 'cpu' | 'memory' | 'disk';
export type Cond =
    | { type: 'state'; is: 'on' | 'off' }
    | { type: 'hours'; from: string; to: string; zone: string }
    | { type: 'days'; days: number[]; zone: string }
    | { type: 'players'; is: 'none' | 'atleast'; count?: number }
    | { type: Measure; is: 'over' | 'under'; percent: number }
    | { type: 'uptime'; is: 'over' | 'under'; minutes: number }
    | { type: 'backup'; hours: number }
    | { type: 'backups'; is: 'atleast' | 'fewer'; count: number }
    | { type: 'file'; path: string; is: 'there' | 'missing' | 'over' | 'under'; mb?: number }
    | { type: 'before'; is: 'worked' | 'failed' | 'skipped' };
export interface Check {
    c: Cond;
    good: boolean | null;
    now: number | string | null;
}
export type When =
    | { type: 'time'; at: At }
    | { type: 'on' | 'off' | 'crash' | 'hand' }
    | { type: Measure; over: number; minutes: number }
    | { type: 'console'; text: string; ignore_chat?: boolean }
    | { type: 'empty'; minutes: number }
    | { type: 'backup'; result: 'done' | 'failed' }
    | { type: 'players'; at_least: number }
    | { type: 'offline'; minutes: number }
    | { type: 'installed' }
    | { type: 'update'; of: 'build' | 'version'; tell: boolean }
    | { type: 'idle'; minutes: number; cpu: number; net: number };
export interface Only {
    state?: 'on' | 'off';
    hours?: { from: string; to: string };
    days?: number[];
    zone?: string;
    /** Instead of the three above: a list, and whether all of it must hold or one is enough. */
    match?: 'all' | 'any';
    check?: Cond[];
    limit?: { times: number; minutes: number; tell: boolean };
}
export interface Header {
    name: string;
    value: string;
}
/** `key` is only for the page and never saved. `again`: tried again when it fails. */
export type Step = { key?: number; go_on: boolean; again?: { times: number; seconds: number } } & (
    | { type: 'command'; text: string }
    | { type: 'message'; text: string; with: string }
    | { type: 'start' }
    | { type: 'stop' | 'restart'; ahead: number; text?: string; with?: string }
    | { type: 'backup'; room: boolean }
    | { type: 'files'; folder: string; pattern: string; days: number; keep: number }
    | { type: 'web'; method: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE'; url: string; body?: string; form?: 'json' | 'free'; headers?: Header[] }
    | { type: 'write'; path: string; how: 'new' | 'add'; text: string }
    | { type: 'copy' | 'move'; from: string; to: string; there: 'stop' | 'replace' }
    | { type: 'upgrade'; to: 'build' | 'version' }
    | { type: 'mail'; to?: 'me' | 'owner'; text: string }
    | { type: 'wait'; seconds: number }
    | { type: 'rule'; rule: number }
    | { type: 'await'; match: 'all' | 'any'; if: Cond[]; minutes: number }
    | { type: 'branch'; match: 'all' | 'any'; if: Cond[]; then: Step[]; else: Step[] }
);
export type StepType = Step['type'];
export interface Draft {
    name: string;
    when: When;
    only: Only;
    steps: Step[];
}
export interface Log {
    type: StepType;
    status: 'running' | 'done' | 'failed' | 'cancelled' | 'skipped';
    from: number;
    to?: number;
    note?: string;
    text?: string;
    ahead?: number;
    seconds?: number;
    folder?: string;
    pattern?: string;
    name?: string;
    host?: string;
    code?: number;
    count?: number;
    bytes?: number;
    more?: number;
    /** The place of the step this is about. */
    at?: number;
    took?: 'then' | 'else' | 'neither';
    checks?: Check[];
    /** Who was at work on the server, so that the step waited. */
    waited?: string;
    /** How often it was tried again, and why. */
    tries?: number;
    last?: string;
}
export interface Run {
    id: number;
    rule: number;
    status: 'running' | 'done' | 'failed' | 'cancelled' | 'skipped';
    why: { type: string; at?: string; line?: string; value?: number; name?: string; result?: string; version?: string; before?: string; checks?: Check[]; by?: string };
    note: string | null;
    by: string;
    log: Log[];
    step: number;
    steps: number;
    until: string | null;
    again: number;
    started: string;
    finished: string | null;
}
export interface Rule extends Draft {
    id: number;
    on: boolean;
    note: string | null;
    by: string;
    /** Made by the reader. */
    mine?: boolean;
    next: string | null;
    last?: Run | null;
    /** Times that were left out on purpose and have not passed yet. */
    left_out?: string[];
    /** Off, and on again by itself then. */
    paused?: string | null;
    /** It acts for whoever owns the server. */
    given?: boolean;
    ready?: { id: number; version: number; own: boolean } | null;
}
/** A ready rule of the panel's owner. */
export interface Published extends Draft {
    id: number;
    about: string;
    version: number;
}
/** The owner of the panel stops this server when nobody uses it. */
export interface Rest {
    at: number | null;
    stay: number | null;
    by: string | null;
    may: boolean;
    days: number;
    minutes: number;
    name: string;
}
export interface Newer {
    old?: boolean;
    now?: string;
    said?: string;
    why?: string;
}
export interface Limits {
    rules: number;
    shortest: number;
    often: number;
    days: number;
    console: boolean;
    actions: StepType[];
    /** Steps a rule may have. */
    steps: number;
    /** The number of rules comes from the server's plan. */
    planned: boolean;
    /** Actions, and "console", the server's plan leaves out: not offered. */
    withheld: (StepType | 'console')[];
}
export interface All {
    /** Zrzur Bot is there */
    bot: boolean;
    rules: Rule[];
    limits: Limits;
    rights: string[];
    knows: { chat: boolean; players: boolean; memory: boolean; disk: boolean; cpu: boolean; versions: boolean };
    ready: Published[];
    rest: Rest | null;
    update: { way: 'steam' | 'minecraft' | 'none'; seen: Partial<Record<'build' | 'version', Newer>> | null };
    /** The page of the panel's owner, where no server is there to be asked. */
    owner?: boolean;
    missed_lines: string | null;
}
export interface Tried {
    type: StepType;
    would: 'do' | 'skip' | 'fail' | 'wait';
    took?: 'then' | 'else' | 'neither';
    checks?: Check[];
    match?: 'all' | 'any';
    note?: string;
    text?: string;
    ahead?: number;
    replaces?: string;
    count?: number;
    bytes?: number;
    names?: string[];
    host?: string;
    name?: string;
    seconds?: number;
    over?: boolean;
    steps?: Tried[];
}
export interface Trial {
    state: 'on' | 'off' | null;
    match: 'all' | 'any';
    only: Check[];
    /** Why it would not run, whatever its conditions say. */
    stops: string[];
    runs: boolean;
    busy: string | null;
    steps: Tried[];
}
export interface OldFiles {
    files: { name: string; size: number; changed: string }[];
    more: number;
}
export interface PanelSchedule {
    id: number;
    active: boolean;
    left: string[];
    /** Files its backup leaves out; a rule backs up everything. */
    skips: string[];
    problem: string | null;
    rule: Draft;
}

/** What the panel asks for before a person may have a rule do this. */
export const rightsOf = (step: { type: StepType; ahead?: number; room?: boolean; there?: string }): string[] => {
    const own: Partial<Record<StepType, string[]>> = {
        command: ['control.console'],
        message: ['control.console'],
        start: ['control.start'],
        stop: ['control.stop'],
        restart: ['control.restart'],
        backup: ['backup.create'],
        files: ['file.read', 'file.delete'],
        write: ['file.read', 'file.create', 'file.update'],
        copy: ['file.read', 'file.create', 'file.update'],
        move: ['file.read', 'file.update'],
        upgrade: ['ext.versions.change'],
    };
    return [...(own[step.type] ?? []), ...(step.ahead ? ['control.console'] : []), ...(step.room ? ['backup.delete'] : []), ...(step.there === 'replace' ? ['file.delete'] : [])];
};

/** Steps where doing it twice comes to the same as doing it once. The panel decides; this only shows the choice. */
export const repeats = (step: Step) => ['start', 'stop', 'backup', 'files', 'copy', 'move', 'upgrade'].includes(step.type) || (step.type === 'write' && step.how === 'new') || (step.type === 'web' && ['GET', 'PUT', 'DELETE'].includes(step.method));

/** "In a server" or "for the owner of the panel": the same forms ask at another address then. */
export const Owner = createContext(false);

const long = { timeout: 45_000 };

export function useApi() {
    const owner = useContext(Owner);
    const uuid = useCurrentServer()?.attributes.uuid ?? 'owner';
    const at = owner ? '/api/admin/extensions/automation' : `/api/client/servers/${uuid}/extensions/automation`;
    return {
        owner,
        key: (...rest: (string | number)[]) => ['automation', owner ? 'owner' : uuid, ...rest],
        get: async <T>(path: string) => (await http.get<T>(at + path, long)).data,
        post: async <T = unknown>(path: string, body: object = {}) => (await http.post<T>(at + path, body, long)).data,
        put: async <T = unknown>(path: string, body: object) => (await http.put<T>(at + path, body, long)).data,
        remove: async (path: string) => (await http.delete(at + path, long)).data,
    };
}

export type Say = ReturnType<typeof useExtensionTranslation>['t'];
type Stop = { stop?: string; about?: Record<string, string | number> };

/** Our own answers carry a word when something cannot be done; the languages have a sentence for each. */
export const stopOf = (error: unknown): Stop => (error as { response?: { data?: Stop } } | null)?.response?.data ?? {};

export function problem(t: Say, error: unknown): string {
    const { stop, about = {} } = stopOf(error);
    return typeof stop === 'string' ? t(`stops.${stop}`, { name: '', right: '', count: '', minutes: '', least: '', most: '', ...about }) : httpErrorToHuman(error);
}
