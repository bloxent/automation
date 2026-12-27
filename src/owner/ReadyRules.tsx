import { Button, Card, DropdownMenu, Input, Switch, toast } from '@pterodactyl/sdk';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { Ellipsis } from 'lucide-react';
import { useState } from 'react';
import { useApi } from '../api';
import { Sentence } from '../Sentence';
import { Box, Dot, Field, Wrong } from '../ui';
import { apart, useWords } from '../words';
import type { Owned, Ready } from './api';
import { useScope } from './Scope';
import { Servers } from './Servers';

/** What people can take with one press. */
export function ReadyRules({ owned, onEdit }: { owned: Owned; onEdit: (ready?: Ready) => void }) {
    const { t } = useWords();
    return (
        <div className='autom-form'>
            <div className='autom-owner-top'>
                <p className='autom-quiet'>{t('owner.ready_about')}</p>
                <Button onClick={() => onEdit()}>{t('owner.ready_new')}</Button>
            </div>
            <Card className='autom-rules'>
                {owned.ready.length ? (
                    <ul className='autom-rows'>
                        {owned.ready.map((one) => (
                            <One key={one.id} one={one} owned={owned} onEdit={onEdit} />
                        ))}
                    </ul>
                ) : (
                    <p className='autom-none'>{t('owner.ready_none')}</p>
                )}
            </Card>
            <p className='autom-quiet'>{t('owner.ready_whose')}</p>
        </div>
    );
}

function One({ one, owned, onEdit }: { one: Ready; owned: Owned; onEdit: (ready?: Ready) => void }) {
    const { t, problem } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const scope = useScope();
    const [asking, setAsking] = useState<'delete' | 'servers' | null>(null);
    const again = () => queries.invalidateQueries({ queryKey: api.key('all') });
    const turn = useMutation({
        mutationFn: async (on: boolean) => {
            const whole = await api.get<Ready>(`/ready/${one.id}`);
            return api.put(`/ready/${one.id}`, { ...whole, on });
        },
        onError: (error) => toast.error(problem(error)),
        onSettled: again,
    });
    const edit = async () => {
        try {
            onEdit(await api.get<Ready>(`/ready/${one.id}`));
        } catch (error) {
            toast.error(problem(error));
        }
    };
    const remove = useMutation({ mutationFn: () => api.remove(`/ready/${one.id}`), onSuccess: () => (setAsking(null), void again()) });
    return (
        <li className='autom-row autom-rule' data-off={!one.on || undefined}>
            <Switch checked={turn.isPending ? turn.variables : one.on} disabled={turn.isPending} onChange={(on) => turn.mutate(on)} aria-label={t('owner.publish', { name: one.name })} />
            <div className='autom-row-text'>
                <h3 className='autom-row-name'>
                    <bdi>{one.name}</bdi>
                </h3>
                {one.about && <p className='autom-quiet'>{one.about}</p>}
                <Sentence rule={one} />
                <p className='autom-quiet autom-row-times'>
                    <span>{scope(one, owned)}</span>
                    {one.fresh && <span>{t('owner.fresh_short')}</span>}
                    {one.used > 0 ? (
                        <button type='button' className='autom-last' onClick={() => setAsking('servers')}>
                            {t('owner.used', { count: one.used })}
                            {one.older > 0 && `, ${t('owner.older', { count: one.older })}`}
                        </button>
                    ) : (
                        <span>{t('owner.unused')}</span>
                    )}
                </p>
            </div>
            <div className='autom-row-acts'>
                <Button size='small' isSecondary color='grey' onClick={() => void edit()}>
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
                    <DropdownMenu.Item disabled={!one.used} onClick={() => setAsking('servers')}>
                        {t('owner.who')}
                    </DropdownMenu.Item>
                    <DropdownMenu.Item danger onClick={() => setAsking('delete')}>
                        {t('delete.name')}
                    </DropdownMenu.Item>
                </DropdownMenu>
            </div>
            <Box open={asking === 'delete'} onClose={() => setAsking(null)} title={t('delete.title', { name: apart(one.name) })} description={t('owner.ready_delete')}>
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
                <Servers<{ id: number; name: string; short: string; owner: string; older: boolean; own: boolean; given: boolean; on: boolean }> path={`/ready/${one.id}/servers`} title={t('owner.who')} about={apart(one.name)} none={t('owner.unused')} onClose={() => setAsking(null)}>
                    {(row) => (
                        <>
                            <span className='autom-try-line'>
                                <Dot tone={row.on ? 'good' : 'off'} />
                                {t(row.on ? 'state.on' : 'state.off')}
                            </span>
                            <span className='autom-quiet'>{[row.older ? t('owner.row_older') : '', row.own ? t('owner.row_own') : '', row.given ? t('owner.row_given') : ''].filter(Boolean).join(t('comma'))}</span>
                        </>
                    )}
                </Servers>
            )}
        </li>
    );
}

/** The part of the form that a rule of a server does not have. */
export function ReadyFields({ about, fresh, onChange }: { about: string; fresh: boolean; onChange: (part: { about?: string; fresh?: boolean }) => void }) {
    const { t } = useWords();
    return (
        <Card title={t('owner.people')} className='autom-part'>
            <div className='autom-form'>
                <Field label={t('owner.about_field')} help={t('owner.about_help')}>{(id, described) => <Input id={id} aria-describedby={described} maxLength={300} value={about} onChange={(event) => onChange({ about: event.target.value })} />}</Field>
                <Switch label={t('owner.fresh')} description={t('owner.fresh_help')} checked={fresh} onChange={(fresh) => onChange({ fresh })} />
            </div>
        </Card>
    );
}

