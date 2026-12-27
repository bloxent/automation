import { Button, toast } from '@pterodactyl/sdk';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { rightsOf, useApi, type All, type Draft, type Published } from './api';
import { ready, type Ready } from './ready';
import { every } from './tree';
import { Sentence } from './Sentence';
import { apart, here, useWords } from './words';
import { Box } from './ui';

/** Rules to take with one press, or to change first. */
export function ReadyOnes({ all, dialog, onChange, onClose }: { all: All; dialog?: boolean; onChange: (draft: Draft) => void; onClose?: () => void }) {
    const { t, problem } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const take = useMutation({
        mutationFn: ({ draft }: Ready) => api.post('/rules', { ...draft, on: true }),
        onSuccess: (_, { draft }) => {
            toast.success(t('taken', { name: draft.name }));
            void queries.invalidateQueries({ queryKey: api.key('all') });
            onClose?.();
        },
        onError: (error) => toast.error(problem(error)),
    });
    const got = useMutation({
        mutationFn: (one: Published) => api.post(`/ready/${one.id}`, { version: one.version }),
        onSuccess: (_, one) => {
            toast.success(t('taken', { name: one.name }));
            void queries.invalidateQueries({ queryKey: api.key('all') });
            onClose?.();
        },
        // It may have changed since it was read here: then the list shows how it is now.
        onError: (error) => (toast.error(problem(error)), void queries.invalidateQueries({ queryKey: api.key('all') })),
    });
    const list = (
        <ul className='autom-ready'>
            {all.ready.map((one) => {
                const have = all.rules.some((rule) => rule.ready?.id === one.id);
                const steps = every(one.steps);
                const no = steps.some((step) => !all.limits.actions.includes(step.type) || (all.limits.withheld as string[]).includes(step.type)) ? 'no_action' : steps.some((step) => rightsOf(step).some((right) => !all.rights.includes(right))) ? 'no_right' : one.when.type === 'update' && all.update.way === 'none' ? 'no_update' : (one.when.type === 'empty' || one.when.type === 'players') && !all.knows.players ? 'no_players' : null;
                return (
                    <li key={`own-${one.id}`} data-off={no ? '' : undefined}>
                        <h3>
                            <bdi>{one.name}</bdi>
                        </h3>
                        <p className='autom-quiet autom-ready-about'>{one.about || t('ready.from_owner')}</p>
                        <Sentence rule={one} />
                        {have || no ? (
                            <p className='autom-quiet'>{t(have ? 'ready.have' : `ready.${no}`)}</p>
                        ) : (
                            <div className='autom-acts'>
                                <Button size='small' isLoading={got.isPending && got.variables.id === one.id} disabled={got.isPending || take.isPending} onClick={() => got.mutate(one)}>
                                    {t('ready.take')}
                                </Button>
                            </div>
                        )}
                    </li>
                );
            })}
            {ready(t, all).map((one) => (
                <li key={one.id} data-off={one.no ? '' : undefined}>
                    <h3>{one.draft.name}</h3>
                    <Sentence rule={one.draft} />
                    {one.no ? (
                        <p className='autom-quiet'>{t(`ready.no_${one.no}`)}</p>
                    ) : (
                        <div className='autom-acts'>
                            <Button size='small' isLoading={take.isPending && take.variables.id === one.id} disabled={take.isPending} onClick={() => take.mutate(one)}>
                                {t('ready.take')}
                            </Button>
                            <Button size='small' isSecondary color='grey' disabled={take.isPending} onClick={() => onChange(one.draft)}>
                                {t('ready.change')}
                            </Button>
                        </div>
                    )}
                </li>
            ))}
        </ul>
    );
    return dialog ? (
        <Box open onClose={() => onClose?.()} title={t('more.ready')} description={t('ready.about', { zone: apart(here()) })}>
            {list}
        </Box>
    ) : (
        list
    );
}
