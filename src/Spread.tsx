import { Button, Input, Switch } from '@pterodactyl/sdk';
import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { problem, useApi, type Rule } from './api';
import { Box, Dot, Pending, Wrong } from './ui';
import { apart, useWords } from './words';

interface Target {
    id: string;
    name: string;
    game: string;
    same: boolean;
}
interface Result {
    id: string;
    count?: number;
    stop?: string;
    about?: Record<string, string | number>;
}

/** The rule goes to other servers. Each one says for itself whether it takes it. */
export function Spread({ rule, onClose }: { rule: Rule; onClose: () => void }) {
    const { t } = useWords();
    const api = useApi();
    const [typed, setTyped] = useState('');
    const [word, setWord] = useState('');
    const [chosen, setChosen] = useState<Target[]>([]);
    const [on, setOn] = useState(true);
    useEffect(() => {
        const wait = setTimeout(() => setWord(typed.trim()), 300);
        return () => clearTimeout(wait);
    }, [typed]);
    const { data, error, refetch } = useQuery({ queryKey: api.key('servers', word), queryFn: () => api.get<{ servers: Target[]; more: boolean }>(`/servers?q=${encodeURIComponent(word)}`), placeholderData: keepPreviousData, staleTime: 30_000 });
    const copy = useMutation({ mutationFn: () => api.post<{ servers: Result[] }>(`/rules/${rule.id}/copy`, { servers: chosen.map((one) => one.id), on }) });
    const ids = new Set(chosen.map((one) => one.id));
    // The chosen ones stay in sight while something else is looked for.
    const list = [...chosen.filter((one) => !data?.servers.some((other) => other.id === one.id)), ...(data?.servers ?? [])];
    const other = chosen.some((one) => !one.same);
    return (
        <Box open onClose={onClose} title={t('spread.title', { name: apart(rule.name) })} description={t('spread.about')}>
            {copy.data ? (
                <div className='autom-form'>
                    <ul className='autom-checks' role='status'>
                        {copy.data.servers.map((one) => (
                            <li key={one.id}>
                                <Dot tone={one.stop ? 'bad' : 'good'} />
                                <span>
                                    <bdi className='autom-spread-name'>{chosen.find((target) => target.id === one.id)?.name}</bdi>
                                    <span className='autom-quiet'>{one.stop ? problem(t, { response: { data: one } }) : t(on ? 'spread.done_on' : 'spread.done_off', { count: one.count ?? 1 })}</span>
                                </span>
                            </li>
                        ))}
                    </ul>
                    <div className='autom-ends'>
                        <Button onClick={onClose}>{t('spread.close')}</Button>
                    </div>
                </div>
            ) : !data ? (
                <Pending error={error} again={() => void refetch()} />
            ) : !data.servers.length && !word ? (
                <p className='autom-none'>{t('spread.none')}</p>
            ) : (
                <div className='autom-form'>
                    <Input type='search' aria-label={t('spread.search')} placeholder={t('spread.search')} value={typed} onChange={(event) => setTyped(event.target.value)} />
                    <ul className='autom-long autom-choose' tabIndex={0} aria-label={t('spread.servers')}>
                        {list.map((one) => (
                            <li key={one.id}>
                                <label>
                                    <input type='checkbox' checked={ids.has(one.id)} disabled={!ids.has(one.id) && chosen.length >= 50} onChange={() => setChosen(ids.has(one.id) ? chosen.filter((each) => each.id !== one.id) : [...chosen, one])} />
                                    <bdi>{one.name}</bdi>
                                    <span className='autom-quiet'>
                                        <bdi>{one.game}</bdi>
                                    </span>
                                </label>
                            </li>
                        ))}
                        {!list.length && <li className='autom-quiet'>{t('spread.nothing')}</li>}
                    </ul>
                    {data.more && <p className='autom-quiet'>{t('spread.more')}</p>}
                    {other && <p className='autom-quiet'>{t('spread.other')}</p>}
                    <Switch label={t('spread.on')} checked={on} onChange={setOn} />
                    <Wrong error={copy.error} />
                    <div className='autom-ends'>
                        <Button isSecondary color='grey' onClick={onClose}>
                            {t('cancel')}
                        </Button>
                        <Button disabled={!chosen.length} isLoading={copy.isPending} onClick={() => copy.mutate()}>
                            {t('spread.copy', { count: chosen.length })}
                        </Button>
                    </div>
                </div>
            )}
        </Box>
    );
}
