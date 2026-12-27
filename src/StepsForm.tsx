import { Button, Select, Switch } from '@pterodactyl/sdk';
import { ArrowDown, ArrowUp, ChevronDown, GripVertical, Trash2 } from 'lucide-react';
import { createContext, useContext, useEffect, useRef, useState, type PointerEvent } from 'react';
import { repeats, rightsOf, type All, type Step, type StepType, type When } from './api';
import { Conditions } from './conditions';
import { find, fresh, inList, next, places, put, type Place } from './order';
import { usePhrases } from './phrases';
import { StepFields } from './StepFields';
import { every } from './tree';
import { Field, Picks, Plain, Risk, Wrong } from './ui';
import { first, span, useWords } from './words';

const types: StepType[] = ['command', 'message', 'start', 'stop', 'restart', 'backup', 'upgrade', 'files', 'write', 'copy', 'move', 'web', 'mail', 'wait', 'await', 'branch', 'rule'];
const waits = [30, 60, 300, 900];

interface Tree {
    all: All;
    self?: number;
    when: When;
    steps: Step[];
    bad: { place: number; error: unknown } | null;
    room: number;
    open: number | null;
    held: number | null;
    setOpen: (key: number | null) => void;
    onChange: (steps: Step[]) => void;
    grab: (event: PointerEvent, key: number) => void;
    step: (key: number, by: 1 | -1) => void;
}
const Tree = createContext<Tree>(null as unknown as Tree);

/** The steps as the list a person reads, each opened where it stands, and put in order by dragging, with the arrow keys or with the arrows of an open one. */
export function StepsForm({ all, self, when, steps, bad, onChange }: { all: All; self?: number; when: When; steps: Step[]; bad: { place: number; error: unknown } | null; onChange: (steps: Step[]) => void }) {
    const { t } = useWords();
    const [open, setOpen] = useState<number | null>(null);
    const [said, setSaid] = useState('');
    const [held, setHeld] = useState<number | null>(null);
    const [gap, setGap] = useState<{ top: number; from: number; to: number } | null>(null);
    const root = useRef<HTMLDivElement>(null);
    const focus = useRef<number | null>(null);
    const stop = useRef<(() => void) | null>(null);
    useEffect(() => () => stop.current?.(), []);
    useEffect(() => {
        const wrong = bad && steps[bad.place]?.key;
        if (wrong) setOpen(wrong);
    }, [bad?.error]);
    useEffect(() => {
        if (focus.current === null) return;
        document.getElementById(`autom-grip-${focus.current}`)?.focus();
        focus.current = null;
    }, [steps]);

    const move = (key: number, to: Place) => {
        const after = put(steps, key, to);
        if (after === steps) return;
        const now = find(after, key);
        onChange(after);
        if (now) setSaid(t('steps.moved', { number: now.at + 1, where: now.list === '' ? '' : t(now.list.endsWith('then') ? 'steps.in_then' : 'steps.in_else') }));
    };

    /** The places are measured once, when it is picked up: while it is held only the held one and the line move. */
    const grab = (event: PointerEvent, key: number) => {
        const from = find(steps, key);
        const box = root.current;
        const row = box?.querySelector<HTMLElement>(`[data-step="${key}"]`);
        if (!from || !box || !row || event.button !== 0) return;
        event.preventDefault();
        const grip = event.currentTarget as HTMLElement;
        grip.focus();
        grip.setPointerCapture(event.pointerId);
        const outer = box.getBoundingClientRect();
        const rtl = getComputedStyle(box).direction === 'rtl';
        const top = outer.top + window.scrollY;
        const measured = places(steps, from.step).flatMap((place) => {
            const list = box.querySelector<HTMLElement>(`[data-list="${place.list}"]`);
            if (!list) return [];
            const rows = list.querySelectorAll<HTMLElement>(':scope > [data-step]');
            const at = rows[place.at]?.getBoundingClientRect();
            const before = rows[place.at - 1]?.getBoundingClientRect();
            const inside = list.getBoundingClientRect();
            const y = at && before ? (at.top + before.bottom) / 2 : at ? at.top - 4 : before ? before.bottom + 4 : inside.top + inside.height / 2;
            return [{ place, y: y + window.scrollY, from: rtl ? outer.right - inside.right : inside.left - outer.left, to: rtl ? inside.left - outer.left : outer.right - inside.right }];
        });
        const start = event.clientY + window.scrollY;
        let pointer = event.clientY;
        let moved = false;
        let target: (typeof measured)[number] | undefined;
        let frame = 0;
        const draw = () => {
            const y = pointer + window.scrollY;
            moved ||= Math.abs(y - start) > 4;
            if (moved) {
                setHeld(key);
                row.style.transform = `translateY(${y - start}px)`;
                target = measured.reduce((best, one) => (Math.abs(one.y - y) < Math.abs(best.y - y) ? one : best), measured[0]!);
                setGap({ top: target.y - top, from: target.from, to: target.to });
                const by = pointer < 80 ? -8 : pointer > window.innerHeight - 80 ? 8 : 0;
                if (by) window.scrollBy(0, by);
            }
            frame = requestAnimationFrame(draw);
        };
        const end = (drop: boolean) => {
            stop.current = null;
            cancelAnimationFrame(frame);
            grip.removeEventListener('pointermove', follow);
            grip.removeEventListener('pointerup', up);
            grip.removeEventListener('pointercancel', cancel);
            window.removeEventListener('keydown', escape, true);
            row.style.transform = '';
            setHeld(null);
            setGap(null);
            if (drop && moved && target) move(key, target.place);
        };
        const follow = (event: globalThis.PointerEvent) => void (pointer = event.clientY);
        const up = () => end(true);
        const cancel = () => end(false);
        const escape = (event: KeyboardEvent) => {
            if (event.key !== 'Escape') return;
            event.preventDefault();
            event.stopPropagation();
            end(false);
        };
        grip.addEventListener('pointermove', follow);
        grip.addEventListener('pointerup', up);
        grip.addEventListener('pointercancel', cancel);
        window.addEventListener('keydown', escape, true);
        stop.current = cancel;
        frame = requestAnimationFrame(draw);
    };
    const step = (key: number, by: 1 | -1) => {
        const to = next(steps, key, by);
        if (!to) return;
        if (document.activeElement?.id === `autom-grip-${key}`) focus.current = key;
        move(key, to);
    };
    const most = all.limits.steps;
    const room = most - every(steps).length;
    return (
        <Tree.Provider value={{ all, self, when, steps, bad, room, open, held, setOpen, onChange, grab, step }}>
            <div ref={root} className='autom-form autom-order' data-held={held !== null || undefined}>
                {steps.length > 0 && <Rows steps={steps} list='' />}
                {steps.length > 1 && <p className='autom-quiet'>{t('steps.order')}</p>}
                {gap && <span aria-hidden className='autom-gap' style={{ top: gap.top, insetInlineStart: gap.from, insetInlineEnd: gap.to }} />}
                {room > 0 ? <Add list='' empty={!steps.length} /> : <p className='autom-quiet'>{t('steps.full', { count: most })}</p>}
                <p className='autom-hidden' role='status'>
                    {said}
                </p>
            </div>
        </Tree.Provider>
    );
}

function Rows({ steps, list }: { steps: Step[]; list: string }) {
    return (
        <ol className='autom-steps' data-list={list}>
            {steps.map((step, place) => (
                <Row key={step.key} step={step} place={place} count={steps.length} list={list} />
            ))}
        </ol>
    );
}

function Row({ step, place, count, list }: { step: Step; place: number; count: number; list: string }) {
    const { t, locale } = useWords();
    const { all, self, when, steps, bad, open, held, setOpen, onChange, grab, step: go } = useContext(Tree);
    const say = usePhrases(all.rules);
    const key = step.key!;
    const wrong = list === '' && bad?.place === place;
    const shown = open === key;
    const change = (after: Step) => onChange(inList(steps, list, (some) => some.map((one) => (one.key === key ? after : one))));
    const title = first(step.type === 'branch' ? t('outline.if', { what: say.conds(step.if, step.match) }) : blank(step) ? t(`act.${step.type}`) : say.step(step, list === '' && place === 0 ? when : undefined), locale);
    const switches = (one: Step, depth = 0): boolean =>
        one.type === 'stop' || one.type === 'restart' || one.type === 'upgrade' || (one.type === 'rule' && depth < 3 && !!all.rules.find((rule) => rule.id === one.rule)?.steps.some((inside) => every([inside]).some((each) => switches(each, depth + 1))));
    const goes = (place < count - 1 || step.type === 'await') && step.type !== 'wait' && step.type !== 'branch';
    return (
        <li className='autom-step' data-step={key} data-bad={wrong || undefined} data-held={held === key || undefined}>
            <div className='autom-step-head'>
                <button
                    type='button'
                    id={`autom-grip-${key}`}
                    className='autom-plain autom-grip'
                    aria-label={t('steps.grip', { number: place + 1, what: title })}
                    title={t('steps.order')}
                    onPointerDown={(event) => grab(event, key)}
                    onKeyDown={(event) => {
                        const by = event.key === 'ArrowUp' ? -1 : event.key === 'ArrowDown' ? 1 : 0;
                        if (!by) return;
                        event.preventDefault();
                        go(key, by);
                    }}
                >
                    <GripVertical aria-hidden />
                </button>
                <button type='button' className='autom-step-name' aria-expanded={shown} onClick={() => setOpen(shown ? null : key)}>
                    <span className='autom-step-number'>{place + 1}</span>
                    <span className='autom-step-title'>{title}</span>
                    <ChevronDown aria-hidden />
                </button>
                <Plain label={t('steps.away')} onClick={() => onChange(inList(steps, list, (some) => some.filter((one) => one.key !== key)))}>
                    <Trash2 aria-hidden />
                </Plain>
            </div>
            {shown && (
                <div className='autom-step-form autom-in'>
                    {step.type === 'branch' ? (
                        <Conditions all={all} before={list !== '' || place > 0} match={step.match} check={step.if} onChange={(match, check) => change({ ...step, match, if: check })} />
                    ) : (
                        <StepFields step={step} all={all} before={list !== '' || place > 0} others={all.rules.filter((rule) => rule.id !== self)} onChange={change} />
                    )}
                    {repeats(step) && (
                        <>
                            <Switch label={t('retry.name')} checked={!!step.again} onChange={(on) => change({ ...step, again: on ? { times: 3, seconds: 60 } : undefined })} />
                            {step.again && (
                                <div className='autom-fields'>
                                    <Field label={t('retry.times')}>{(id) => <Select id={id} value={step.again!.times} options={[1, 2, 3, 4, 5].map((value) => ({ value, label: String(value) }))} onChange={(times) => change({ ...step, again: { ...step.again!, times: Number(times) } })} />}</Field>
                                    <Field label={t('retry.after')}>{(id) => <Select id={id} value={step.again!.seconds} options={waits.map((value) => ({ value, label: span(value, locale) }))} onChange={(seconds) => change({ ...step, again: { ...step.again!, seconds: Number(seconds) } })} />}</Field>
                                </div>
                            )}
                        </>
                    )}
                    {goes && <Switch label={t(step.type === 'await' ? 'steps.go_anyway' : 'steps.go_on')} checked={step.go_on} onChange={(go_on) => change({ ...step, go_on })} />}
                    <div className='autom-step-ends'>
                        <Plain label={t('steps.up')} disabled={!next(steps, key, -1)} onClick={() => go(key, -1)}>
                            <ArrowUp aria-hidden />
                        </Plain>
                        <Plain label={t('steps.down')} disabled={!next(steps, key, 1)} onClick={() => go(key, 1)}>
                            <ArrowDown aria-hidden />
                        </Plain>
                        <Button size='small' isSecondary color='grey' onClick={() => setOpen(null)}>
                            {t('steps.close')}
                        </Button>
                    </div>
                </div>
            )}
            {when.type === 'console' && switches(step) && <Risk>{t('hints.risk')}</Risk>}
            {step.type === 'branch' &&
                (['then', 'else'] as const).map((side) => (
                    <section key={side} className='autom-side' aria-label={t(`branch.${side}`)}>
                        <p className='autom-label'>{t(`branch.${side}`)}</p>
                        {step[side].length ? <Rows steps={step[side]} list={`${key}/${side}`} /> : <p className='autom-empty autom-quiet' data-list={`${key}/${side}`}>{t('steps.empty')}</p>}
                        <Add list={`${key}/${side}`} inside />
                    </section>
                ))}
            {wrong && <Bad error={bad.error} />}
        </li>
    );
}

/** Nothing written yet: then a sentence about it would have a hole. */
const blank = (step: Step) => ('text' in step && step.type !== 'write' && step.type !== 'stop' && step.type !== 'restart' && !step.text) || (step.type === 'web' && !step.url) || (step.type === 'write' && !step.path) || ((step.type === 'copy' || step.type === 'move') && (!step.from || !step.to));

function Add({ list, inside, empty }: { list: string; inside?: boolean; empty?: boolean }) {
    const { t } = useWords();
    const { all, self, when, steps, room, setOpen, onChange } = useContext(Tree);
    const [asked, setAsked] = useState(false);
    const others = all.rules.filter((rule) => rule.id !== self);
    const go = { go_on: false };
    const say = 'say {text}';
    const make: Record<StepType, () => Step> = {
        command: () => ({ type: 'command', text: '', ...go }),
        message: () => ({ type: 'message', text: '', with: say, ...go }),
        start: () => ({ type: 'start', ...go }),
        stop: () => ({ type: 'stop', ahead: 5, text: t('texts.stop'), with: say, ...go }),
        restart: () => ({ type: 'restart', ahead: 5, text: t('texts.restart'), with: say, ...go }),
        backup: () => ({ type: 'backup', room: false, ...go }),
        files: () => ({ type: 'files', folder: 'logs', pattern: '*.log.gz', days: 14, keep: 5, ...go }),
        write: () => ({ type: 'write', path: '', how: 'new', text: '', ...go }),
        copy: () => ({ type: 'copy', from: '', to: '', there: 'stop', ...go }),
        move: () => ({ type: 'move', from: '', to: '', there: 'stop', ...go }),
        upgrade: () => ({ type: 'upgrade', to: 'build', ...go }),
        web: () => ({ type: 'web', method: 'POST', url: '', body: '', ...go }),
        mail: () => ({ type: 'mail', to: all.owner ? 'owner' : 'me', text: when.type === 'update' ? t('texts.update') : '', ...go }),
        wait: () => ({ type: 'wait', seconds: 60, ...go }),
        rule: () => ({ type: 'rule', rule: others[0]!.id, ...go }),
        await: () => ({ type: 'await', match: 'all', if: [all.knows.players ? { type: 'players', is: 'none' } : { type: 'state', is: 'off' }], minutes: 30, ...go }),
        branch: () => ({ type: 'branch', match: 'all', if: [{ type: 'state', is: 'on' }], then: [], else: [], ...go }),
    };
    const no = (type: StepType) => (!all.limits.actions.includes(type) ? t('ready.no_action') : rightsOf({ type }).some((right) => !all.rights.includes(right)) ? t('ready.no_right') : type === 'rule' && !others.length ? t('hints.no_rules') : undefined);
    const offered = types.filter((type) => !all.limits.withheld.includes(type) && !(inside && type === 'branch') && !(type === 'upgrade' && !all.knows.versions) && !(type === 'rule' && all.owner) && !(when.type === 'update' && when.tell && type !== 'mail'));
    if (room <= 0) return null;
    if (inside && !asked)
        return (
            <button type='button' className='autom-link autom-add-link' onClick={() => setAsked(true)}>
                {t('steps.add')}
            </button>
        );
    return (
        <div className='autom-add'>
            <p className='autom-label'>{t(empty || inside ? 'steps.first' : 'steps.more')}</p>
            <Picks
                label={t('steps.first')}
                picked={[]}
                options={offered.map((type) => ({ value: type, label: t(type === 'mail' && all.bot ? 'act.mail_zrzur' : `act.${type}`), disabled: !!no(type), why: no(type) }))}
                onPick={(type) => {
                    const step = fresh(make[type]());
                    onChange(inList(steps, list, (some) => [...some, step]));
                    setOpen(step.key!);
                    setAsked(false);
                }}
            />
        </div>
    );
}

function Bad({ error }: { error: unknown }) {
    const at = useRef<HTMLDivElement>(null);
    useEffect(() => void at.current?.scrollIntoView({ block: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }), [error]);
    return (
        <div ref={at}>
            <Wrong error={error} />
        </div>
    );
}
