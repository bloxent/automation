import { Button, Input, toast } from '@pterodactyl/sdk';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useApi, type Rule } from './api';
import { Box, Field, Picks, Wrong } from './ui';
import { apart, exactly, here, span, useWords } from './words';

/** What a field for a date and time takes, in the time of the reader. */
const local = (date: Date) => new Date(date.getTime() - date.getTimezoneOffset() * 60_000).toISOString().slice(0, 16);
const later = (days: number) => local(new Date(Date.now() + days * 86_400_000));

/** Off until a date, and on again by itself. */
export function Pause({ rule, onClose }: { rule: Rule; onClose: () => void }) {
    const { t, locale } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const [until, setUntil] = useState(() => (rule.paused ? local(new Date(rule.paused)) : later(1)));
    const pause = useMutation({
        mutationFn: () => api.put(`/rules/${rule.id}/pause`, { until: new Date(until).toISOString() }),
        onSuccess: () => {
            toast.success(t('pause.done', { name: rule.name, when: exactly(new Date(until).toISOString(), locale) }));
            void queries.invalidateQueries({ queryKey: api.key('all') });
            onClose();
        },
    });
    const good = !Number.isNaN(new Date(until).getTime());
    return (
        <Box open onClose={onClose} title={t('pause.title', { name: apart(rule.name) })} description={t('pause.about')}>
            <div className='autom-form'>
                <Picks one label={t('pause.for')} picked={[]} options={[1, 3, 7, 30].map((days) => ({ value: days, label: span(days * 86_400, locale) }))} onPick={(days) => setUntil(later(days))} />
                <Field label={t('pause.until', { zone: apart(here()) })}>{(id) => <Input id={id} type='datetime-local' dir='ltr' min={local(new Date())} max={later(365)} value={until} onChange={(event) => setUntil(event.target.value)} />}</Field>
                <Wrong error={pause.error} />
                <div className='autom-ends'>
                    <Button isSecondary color='grey' onClick={onClose}>
                        {t('cancel')}
                    </Button>
                    <Button disabled={!good} isLoading={pause.isPending} onClick={() => pause.mutate()}>
                        {t('pause.name')}
                    </Button>
                </div>
            </div>
        </Box>
    );
}
