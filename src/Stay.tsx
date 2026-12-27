import { Alert, Button, Select } from '@pterodactyl/sdk';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useApi, type Rest } from './api';
import { askAgain } from './plans';
import { Box, Field, Wrong } from './ui';
import { exactly, span, useWords } from './words';

const at = (seconds: number) => new Date(seconds * 1000).toISOString();

/** The owner of the panel stops servers nobody uses. Here people see when, and keep theirs on. */
export function Stay({ rest }: { rest: Rest }) {
    const { t, locale, dir } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const [asking, setAsking] = useState(false);
    const [hours, setHours] = useState(8);
    const set = useMutation({
        mutationFn: (hours: number | null) => api.put('/stay', { hours }),
        onSuccess: () => {
            setAsking(false);
            void queries.invalidateQueries({ queryKey: api.key('all') });
            askAgain();
        },
    });
    const choices = [1, 3, 8, 24, 72, 168, 336, 720].filter((one) => one <= rest.days * 24);
    const words = rest.stay
        ? rest.by
            ? t('stay.until_by', { when: exactly(at(rest.stay), locale), name: rest.by })
            : t('stay.until', { when: exactly(at(rest.stay), locale) })
        : rest.at
          ? t('stay.soon', { when: exactly(at(rest.at), locale) })
          : t('stay.about', { span: span(rest.minutes * 60, locale) });
    const button = rest.may && (
        <Button size='small' isSecondary color='grey' isLoading={set.isPending && !asking} onClick={() => (rest.stay ? set.mutate(null) : setAsking(true))}>
            {t(rest.stay ? 'stay.end' : 'stay.keep')}
        </Button>
    );
    const line = (
        <div className={`autom-stay${rest.at ? ' autom-stay-soon' : ''}`} dir={dir}>
            <p>{words}</p>
            {button}
        </div>
    );
    return (
        <>
            {rest.at ? <Alert type='warning'>{line}</Alert> : <div className='autom-quiet'>{line}</div>}
            {!asking && <Wrong error={set.error} />}
            <Box open={asking} onClose={() => setAsking(false)} title={t('stay.keep')} description={t('stay.why')}>
                <Field label={t('stay.long')}>{(id) => <Select id={id} value={choices.includes(hours) ? hours : choices.at(-1)} options={choices.map((value) => ({ value, label: span(value * 3600, locale) }))} onChange={(value) => setHours(Number(value))} />}</Field>
                <Wrong error={set.error} />
                <div className='autom-ends'>
                    <Button isSecondary color='grey' onClick={() => setAsking(false)}>
                        {t('cancel')}
                    </Button>
                    <Button isLoading={set.isPending} onClick={() => set.mutate(Math.min(hours, rest.days * 24))}>
                        {t('stay.keep')}
                    </Button>
                </div>
            </Box>
        </>
    );
}

export function Warned({ rest }: { rest: Rest }) {
    const { loaded } = useWords();
    return loaded ? (
        <div className='autom-page autom-above'>
            <Stay rest={rest} />
        </div>
    ) : null;
}
