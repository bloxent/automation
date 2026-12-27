import type { Step } from './api';

/** A place between two steps. `list`: '' for the rule itself, "12/then" for a side of the branch with the key 12. */
export interface Place {
    list: string;
    at: number;
}

let last = 0;
/** A key of its own for every step, so that the page knows it again wherever it is put. */
export const keyed = <T extends Step>(step: T): T => ({ ...step, key: step.key ?? ++last, ...(step.type === 'branch' ? { then: step.then.map(keyed), else: step.else.map(keyed) } : {}) });
export const fresh = (step: Step): Step => keyed({ ...step, key: undefined });

/** What is saved has no keys. */
export const bare = (steps: Step[]): Step[] =>
    steps.map(({ key: _, ...step }) => (step.type === 'branch' ? { ...step, then: bare(step.then), else: bare(step.else) } : step) as Step);

/** Every place this step may go to, from top to bottom. A branch holds no other branch. */
export function places(steps: Step[], moved: Step, list = ''): Place[] {
    const all: Place[] = [{ list, at: 0 }];
    steps.forEach((step, at) => {
        if (step.type === 'branch' && moved.type !== 'branch') all.push(...places(step.then, moved, `${step.key}/then`), ...places(step.else, moved, `${step.key}/else`));
        all.push({ list, at: at + 1 });
    });
    return all;
}

export function find(steps: Step[], key: number, list = ''): (Place & { step: Step }) | undefined {
    for (const [at, step] of steps.entries()) {
        if (step.key === key) return { list, at, step };
        const inside = step.type === 'branch' ? (find(step.then, key, `${step.key}/then`) ?? find(step.else, key, `${step.key}/else`)) : undefined;
        if (inside) return inside;
    }
    return undefined;
}

/** Changes one list, wherever it is. */
export const inList = (steps: Step[], list: string, change: (steps: Step[]) => Step[]): Step[] => {
    if (list === '') return change(steps);
    const [key, side] = list.split('/') as [string, 'then' | 'else'];
    return steps.map((step) => (step.type === 'branch' && step.key === Number(key) ? { ...step, [side]: change(step[side]) } : step));
};

export function put(steps: Step[], key: number, to: Place): Step[] {
    const from = find(steps, key);
    if (!from) return steps;
    const at = from.list === to.list && to.at > from.at ? to.at - 1 : to.at;
    if (from.list === to.list && at === from.at) return steps;
    const without = inList(steps, from.list, (all) => all.filter((step) => step.key !== key));
    return inList(without, to.list, (all) => [...all.slice(0, at), from.step, ...all.slice(at)]);
}

/** One place up or down, also into a side of a branch and out of it. Undefined at the end of the way. */
export function next(steps: Step[], key: number, by: 1 | -1): Place | undefined {
    const from = find(steps, key);
    if (!from) return undefined;
    const all = places(steps, from.step);
    const here = all.findIndex((one) => one.list === from.list && one.at === from.at);
    // The place right after it is the place where it is; for a branch nothing of its own inside is on the way.
    return all[by < 0 ? here - 1 : here + 2];
}
