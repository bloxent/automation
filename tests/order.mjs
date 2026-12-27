// Moving steps about: node --experimental-strip-types tests/order.mjs
import { bare, find, keyed, next, places, put } from '../src/order.ts';

let asked = 0;
let wrong = 0;
const is = (what, want, got) => {
    asked++;
    if (JSON.stringify(want) === JSON.stringify(got)) return;
    wrong++;
    console.log(`WRONG ${what}: wanted ${JSON.stringify(want)}, got ${JSON.stringify(got)}`);
};
const step = (text) => ({ type: 'command', text });
const branch = (then, other = []) => ({ type: 'branch', match: 'all', if: [], then, else: other });
const plain = [step('a'), branch([step('b'), step('c')], [step('d')]), step('e')];
const steps = plain.map(keyed);
/** a[bc|d]e */
const look = (all) => all.map((one) => (one.type === 'branch' ? `[${look(one.then)}|${look(one.else)}]` : one.text)).join('');
const key = (text, all = steps) => {
    for (const one of all) {
        if (one.text === text) return one.key;
        const inside = one.type === 'branch' ? (key(text, one.then) ?? key(text, one.else)) : undefined;
        if (inside) return inside;
    }
};
is('as it began', 'a[bc|d]e', look(steps));
is('without keys again', plain, bare(steps));
is('each has its own', 6, new Set(['a', 'b', 'c', 'd', 'e'].map((one) => key(one)).concat(steps[1].key)).size);
const walk = (text, by) => {
    const way = [];
    let all = steps;
    for (let n = 0; n < 20; n++) {
        const to = next(all, key(text), by);
        if (!to) break;
        all = put(all, key(text), to);
        way.push(look(all));
    }
    return way;
};
is('the first one all the way down', ['[abc|d]e', '[bac|d]e', '[bca|d]e', '[bc|ad]e', '[bc|da]e', '[bc|d]ae', '[bc|d]ea'], walk('a', 1));
is('the last one all the way up', ['a[bc|de]', 'a[bc|ed]', 'a[bce|d]', 'a[bec|d]', 'a[ebc|d]', 'ae[bc|d]', 'ea[bc|d]'], walk('e', -1));
const fork = steps[1].key;
is('a branch goes over what stands beside it', ['[bc|d]ae', undefined], [look(put(steps, fork, next(steps, fork, -1))), next(put(steps, fork, next(steps, fork, -1)), fork, -1)]);
is('a branch never goes into a branch', true, places([...steps, keyed(branch([step('f')]))], steps[1]).every((one) => one.list === ''));
is('put where it is', true, put(steps, key('a'), { list: '', at: 0 }) === steps && put(steps, key('a'), { list: '', at: 1 }) === steps);
is('a key nobody has', steps, put(steps, 9999, { list: '', at: 0 }));
is('found inside', [`${fork}/else`, 0], (({ list, at }) => [list, at])(find(steps, key('d'))));
// Any number of moves loses nothing and doubles nothing.
let all = steps;
let seed = 7;
const chance = (most) => (seed = (seed * 1103515245 + 12345) % 2147483648) % most;
for (let n = 0; n < 5000; n++) {
    const one = find(all, key(['a', 'b', 'c', 'd', 'e'][chance(5)], all));
    const to = places(all, one.step);
    all = put(all, one.step.key, to[chance(to.length)]);
}
is('5,000 moves', 'abcde', [...look(all).replace(/\W/g, '')].sort().join(''));
console.log(`${asked} asked, ${wrong ? `${wrong} wrong` : 'all right'}`);
process.exitCode = wrong ? 1 : 0;
