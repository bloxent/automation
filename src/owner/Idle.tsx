import { Button, Card, DropdownMenu, Input, Select, Switch } from '@pterodactyl/sdk';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Ellipsis } from 'lucide-react';
import { useState } from 'react';
import { useApi } from '../api';
import { Box, Dot, Field, Picks, Wrong } from '../ui';
import { ago, apart, exactly, span, useWords } from '../words';
import type { Owned, RestRule } from './api';
import { Scope, useScope } from './Scope';
import { Servers } from './Servers';

const start: Omit<RestRule, 'id' | 'saved' | 'watched' | 'quiet' | 'kept'> = { name: '', mode: 'look', eggs: null, nodes: null, minutes: 120, cpu: 10, net: 5, warn: 15, say: null, mail: false, stay: 7 };

/** Servers nobody uses are stopped, and what that saved. */
export function Idle({ owned }: { owned: Owned }) {
    const { t, locale } = useWords();
    const [edit, setEdit] = useState<Partial<RestRule> | null>(null);
    const did = owned.rests.reduce((sum, { saved }) => ({ stops: sum.stops + saved.stops, hours: sum.hours + saved.hours, memory: sum.memory + saved.memory }), { stops: 0, hours: 0, memory: 0 });
    const number = (value: number) => new Intl.NumberFormat(locale, { maximumFractionDigits: 0, numberingSystem: 'latn' }).format(value);
    return (
        <div className='autom-form'>
            <div className='autom-owner-top'>
                <p className='autom-quiet'>{t('idle.about')}</p>
                <Button onClick={() => setEdit({})}>{t('idle.new')}</Button>
            </div>
            {did.stops > 0 && (
                <dl className='autom-sums'>
                    <div>
                        <dt>{t('idle.hours')}</dt>
                        <dd>{number(did.hours)}</dd>
                    </div>
                    <div>
                        <dt>{t('idle.memory')}</dt>
                        <dd>{number(did.memory)}</dd>
                    </div>
                    <div>
                        <dt>{t('idle.stops')}</dt>
                        <dd>{number(did.stops)}</dd>
                    </div>
                </dl>
            )}
            <Card className='autom-rules'>
                {owned.rests.length ? (
                    <ul className='autom-rows'>
                        {owned.rests.map((one) => (
                            <One key={one.id} one={one} owned={owned} number={number} onEdit={() => setEdit(one)} />
                        ))}
                    </ul>
                ) : (
                    <p className='autom-none'>{t('idle.none')}</p>
                )}
            </Card>
            <p className='autom-quiet'>{t('idle.how', { count: owned.days })}</p>
            {edit && <Edit owned={owned} rest={edit} onClose={() => setEdit(null)} />}
        </div>
    );
}

function One({ one, owned, number, onEdit }: { one: RestRule; owned: Owned; number: (value: number) => string; onEdit: () => void }) {
    const { t, locale } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const scope = useScope();
    const [asking, setAsking] = useState<'delete' | 'servers' | null>(null);
    const remove = useMutation({ mutationFn: () => api.remove(`/rests/${one.id}`), onSuccess: () => (setAsking(null), void queries.invalidateQueries({ queryKey: api.key('all') })) });
    const sum = one.mode === 'stop' ? one.saved : one.saved.would;
    return (
        <li className='autom-row autom-rule'>
            <div className='autom-row-text'>
                <h3 className='autom-row-name'>
                    <bdi>{one.name}</bdi>
                </h3>
                <p className='autom-try-line'>
                    <Dot tone={one.mode === 'stop' ? 'good' : one.mode === 'look' ? 'busy' : 'off'} />
                    {t(`idle.is_${one.mode}`, { span: span(one.minutes * 60, locale) })}
                </p>
                <p className='autom-quiet autom-row-times'>
                    <span>{scope(one, owned)}</span>
                    {one.mode !== 'off' && (
                        <button type='button' className='autom-last' onClick={() => setAsking('servers')}>
                            {t('idle.watched', { count: one.watched })}, {t('idle.quiet', { count: one.quiet })}
                        </button>
                    )}
                </p>
                {sum.stops > 0 && one.mode !== 'off' && <p className='autom-quiet'>{t(one.mode === 'stop' ? 'idle.saved' : 'idle.would', { hours: number(sum.hours), memory: number(sum.memory), servers: number(sum.servers) })}</p>}
            </div>
            <div className='autom-row-acts'>
                <Button size='small' isSecondary color='grey' onClick={onEdit}>
                    {t('edit')}
                </Button>
                <DropdownMenu
                    triggerClassName='autom-plain'
                    triggerContent={
                        <>
                            <Ellipsis aria-hidden />
                            <span className='autom-hidden'>{t('more.of', { name: one.name })}</span>
                        </>
                    }
                >
                    <DropdownMenu.Item disabled={one.mode === 'off'} onClick={() => setAsking('servers')}>
                        {t('idle.servers')}
                    </DropdownMenu.Item>
                    <DropdownMenu.Item danger onClick={() => setAsking('delete')}>
                        {t('delete.name')}
                    </DropdownMenu.Item>
                </DropdownMenu>
            </div>
            <Box open={asking === 'delete'} onClose={() => setAsking(null)} title={t('delete.title', { name: apart(one.name) })} description={t('idle.delete')}>
                <Wrong error={remove.error} />
                <div className='autom-ends'>
                    <Button isSecondary color='grey' onClick={() => setAsking(null)}>
                        {t('cancel')}
                    </Button>
                    <Button color='red' isLoading={remove.isPending} onClick={() => remove.mutate()}>
                        {t('delete.name')}
                    </Button>
                </div>
            </Box>
            {asking === 'servers' && (
                <Servers<{ id: number; name: string; short: string; owner: string; cpu: number | null; net: number | null; since: number | null; stay: number | null; note: string | null; off: number | null }> path={`/rests/${one.id}/servers`} title={t('idle.servers')} about={apart(one.name)} none={t('idle.no_servers')} onClose={() => setAsking(null)}>
                    {(row) => (
                        <>
                            <span className='autom-try-line'>
                                <Dot tone={row.off ? 'off' : row.stay ? 'busy' : row.since ? 'warn' : 'good'} />
                                {row.off ? t('idle.row_off', { when: ago(new Date(row.off * 1000).toISOString(), locale) }) : row.stay ? t('stay.until', { when: exactly(new Date(row.stay * 1000).toISOString(), locale) }) : row.since ? t('idle.row_quiet', { when: ago(new Date(row.since * 1000).toISOString(), locale) }) : t('idle.row_used')}
                            </span>
                            {!row.off && row.cpu !== null && <span className='autom-quiet'>{t('idle.row_use', { cpu: row.cpu, net: row.net === null ? '?' : number(Math.ceil(row.net / 1024)) })}</span>}
                            {row.note && <span className='autom-quiet'>{t(`idle.note_${row.note}`)}</span>}
                        </>
                    )}
                </Servers>
            )}
        </li>
    );
}

const whole = (text: string, least: number, most: number) => Math.min(most, Math.max(least, Math.trunc(Number(text)) || least));

function Edit({ owned, rest, onClose }: { owned: Owned; rest: Partial<RestRule>; onClose: () => void }) {
    const { t, locale } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const [wish, setWish] = useState({ ...start, ...rest });
    const change = (part: Partial<typeof wish>) => setWish((before) => ({ ...before, ...part }));
    const save = useMutation({
        mutationFn: () => (rest.id ? api.put(`/rests/${rest.id}`, wish) : api.post('/rests', wish)),
        onSuccess: () => (void queries.invalidateQueries({ queryKey: api.key('all') }), onClose()),
    });
    const spans = (all: number[], chosen: number) => [...new Set([...all, chosen])].sort((a, b) => a - b).map((value) => ({ value, label: value ? span(value * 60, locale) : t('fields.at_once') }));
    const some = (picked: number[] | null) => picked === null || picked.length > 0;
    return (
        <Box open onClose={onClose} title={t(rest.id ? 'idle.edit' : 'idle.new')} description={t('idle.edit_about')}>
            <div className='autom-form'>
                <Field label={t('editor.name')}>{(id) => <Input id={id} maxLength={80} value={wish.name} onChange={(event) => change({ name: event.target.value })} />}</Field>
                <Picks one label={t('idle.mode')} picked={[wish.mode]} options={(['look', 'stop', 'off'] as const).map((value) => ({ value, label: t(`idle.mode_${value}`) }))} onPick={(mode) => change({ mode })} />
                <p className='autom-quiet'>{t(`idle.help_${wish.mode}`)}</p>
                <Scope of='eggs' all={owned.eggs} picked={wish.eggs} onChange={(eggs) => change({ eggs })} />
                <Scope of='nodes' all={owned.nodes} picked={wish.nodes} onChange={(nodes) => change({ nodes })} />
                {wish.mode !== 'off' && (
                    <>
                        <div className='autom-fields'>
                            <Field label={t('fields.for')}>{(id) => <Select id={id} value={wish.minutes} options={spans([15, 30, 60, 120, 240, 480, 1440], wish.minutes)} onChange={(minutes) => change({ minutes: Number(minutes), warn: Math.min(wish.warn, Number(minutes) - 5) })} />}</Field>
                            <Field label={t('fields.idle_cpu')}>{(id) => <Input id={id} type='number' inputMode='numeric' min={1} max={1000} defaultValue={wish.cpu} onChange={(event) => change({ cpu: whole(event.target.value, 1, 1000) })} />}</Field>
                            <Field label={t('fields.idle_net')}>{(id) => <Input id={id} type='number' inputMode='numeric' min={1} max={10000} defaultValue={wish.net} onChange={(event) => change({ net: whole(event.target.value, 1, 10_000) })} />}</Field>
                        </div>
                        <p className='autom-quiet'>{t('hints.idle')}</p>
                    </>
                )}
                {wish.mode === 'stop' && (
                    <>
                        <div className='autom-fields'>
                            <Field label={t('idle.warn')}>{(id) => <Select id={id} value={wish.warn} options={spans([0, 5, 10, 15, 30, 60].filter((value) => value <= wish.minutes - 5), wish.warn)} onChange={(warn) => change({ warn: Number(warn) })} />}</Field>
                            <Field label={t('idle.stay')}>{(id) => <Select id={id} value={wish.stay} options={[...new Set([0, 1, 3, 7, 14, 30, wish.stay])].sort((a, b) => a - b).map((value) => ({ value, label: value ? span(value * 86_400, locale) : t('idle.stay_no') }))} onChange={(stay) => change({ stay: Number(stay) })} />}</Field>
                        </div>
                        {wish.warn > 0 && (
                            <>
                                <Field label={t('idle.say')} help={t('idle.say_help')}>{(id, about) => <Input id={id} aria-describedby={about} className='autom-code' dir='ltr' spellCheck={false} maxLength={300} value={wish.say ?? ''} onChange={(event) => change({ say: event.target.value || null })} />}</Field>
                                <Switch label={t('idle.mail')} checked={wish.mail} onChange={(mail) => change({ mail })} />
                            </>
                        )}
                    </>
                )}
                <Wrong error={save.error} />
                <div className='autom-ends'>
                    <Button isSecondary color='grey' onClick={onClose}>
                        {t('cancel')}
                    </Button>
                    <Button disabled={!wish.name.trim() || !some(wish.eggs) || !some(wish.nodes)} isLoading={save.isPending} onClick={() => save.mutate()}>
                        {t('save')}
                    </Button>
                </div>
            </div>
        </Box>
    );
}
