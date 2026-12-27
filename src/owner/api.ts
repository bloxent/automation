import type { All, Limits, Published } from '../api';

export interface Ready extends Published {
    eggs: number[] | null;
    nodes: number[] | null;
    on: boolean;
    fresh: boolean;
    used: number;
    older: number;
    own: number;
}
interface Sum {
    stops: number;
    servers: number;
    hours: number;
    memory: number;
}
export interface RestRule {
    id: number;
    name: string;
    mode: 'look' | 'stop' | 'off';
    eggs: number[] | null;
    nodes: number[] | null;
    minutes: number;
    cpu: number;
    net: number;
    warn: number;
    say: string | null;
    mail: boolean;
    stay: number;
    saved: Sum & { would: Sum };
    watched: number;
    quiet: number;
    kept: number;
}
export interface Choice {
    id: number;
    name: string;
    of?: string;
}
export interface Owned {
    ready: Ready[];
    rests: RestRule[];
    eggs: Choice[];
    nodes: Choice[];
    limits: Limits;
    versions: boolean;
    days: number;
}

/** For the forms the owner is somebody who may do everything on a server that knows everything: who takes a rule is asked for their own rights then. */
export const asAll = (owned: Owned): All => ({
    owner: true,
    bot: false,
    rules: [],
    ready: [],
    rest: null,
    limits: owned.limits,
    rights: ['control.console', 'control.start', 'control.stop', 'control.restart', 'backup.create', 'backup.delete', 'backup.read', 'file.read', 'file.delete', 'file.create', 'file.update', 'ext.versions.change', 'websocket.connect'],
    knows: { chat: true, players: true, memory: true, disk: true, cpu: true, versions: owned.versions },
    update: { way: 'minecraft', seen: null },
    missed_lines: null,
});
