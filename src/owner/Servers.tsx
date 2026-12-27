import { Button, PanelLink } from '@pterodactyl/sdk';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { useState, type ReactNode } from 'react';
import { useApi } from '../api';
import { Box, Pending } from '../ui';
import { useWords } from '../words';

interface Row {
    id: number;
    name: string;
    short: string;
    owner: string;
}

/** Servers a rule of the owner has to do with, some at a time. */
export function Servers<T extends Row>({ path, title, about, none, children, onClose }: { path: string; title: string; about: string; none: string; children: (row: T) => ReactNode; onClose: () => void }) {
    const { t } = useWords();
    const api = useApi();
    const [page, setPage] = useState(1);
    const { data, error, refetch } = useQuery({ queryKey: api.key(path, page), queryFn: () => api.get<{ total: number; pages: number; servers: T[] }>(`${path}?page=${page}`), placeholderData: keepPreviousData });
    return (
        <Box open onClose={onClose} title={title} description={about}>
            {!data ? (
                <Pending error={error} again={() => void refetch()} />
            ) : !data.total ? (
                <p className='autom-none'>{none}</p>
            ) : (
                <>
                    <ul className='autom-rows'>
                        {data.servers.map((row) => (
                            <li key={row.id} className='autom-row autom-server'>
                                <span className='autom-row-text'>
                                    <PanelLink destination={{ to: '/server/$id', params: { id: row.short } }} className='autom-row-name'>
                                        <bdi>{row.name}</bdi>
                                    </PanelLink>
                                    <span className='autom-quiet'>
                                        <bdi>{row.owner}</bdi>
                                    </span>
                                </span>
                                <span className='autom-server-says'>{children(row)}</span>
                            </li>
                        ))}
                    </ul>
                    {data.pages > 1 && (
                        <div className='autom-ends'>
                            <span className='autom-quiet'>{t('owner.page', { page, pages: data.pages })}</span>
                            <Button size='small' isSecondary color='grey' disabled={page <= 1} onClick={() => setPage(page - 1)}>
                                {t('owner.before')}
                            </Button>
                            <Button size='small' isSecondary color='grey' disabled={page >= data.pages} onClick={() => setPage(page + 1)}>
                                {t('owner.after')}
                            </Button>
                        </div>
                    )}
                </>
            )}
        </Box>
    );
}
