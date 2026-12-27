import { Card, PageContentBlock, PageHeading } from '@pterodactyl/sdk';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { Owner, useApi, type Draft } from '../api';
import { Editor } from '../Editor';
import { useAddress, useStep } from '../step';
import { Pending, Waiting } from '../ui';
import { useWords } from '../words';
import { asAll, type Owned, type Ready } from './api';
import { Idle } from './Idle';
import { ReadyFields, ReadyRules } from './ReadyRules';
import { Scope } from './Scope';

const tabs = ['ready', 'idle'] as const;

export default function Page() {
    return (
        <Owner.Provider value>
            <Pages />
        </Owner.Provider>
    );
}

type View = { page: 'list' } | { page: 'edit'; ready?: Ready };

/** For the owner of the panel: rules people can take, and servers nobody uses. */
function Pages() {
    const { t, dir, loaded } = useWords();
    const api = useApi();
    const [asked, setTab] = useAddress('tab');
    const tab = tabs.find((one) => one === asked) ?? 'ready';
    const [view, setView] = useStep<View>({ page: 'list' }, (view) => (view.page === 'list' ? '' : view.ready ? `ready-${view.ready.id}` : 'new'), (name) => (name === 'new' ? { page: 'edit' } : undefined));
    const all = useQuery({ queryKey: api.key('all'), queryFn: () => api.get<Owned>('/'), refetchInterval: tab === 'idle' ? 60_000 : false });
    if (!loaded) return <Waiting />;
    return (
        <PageContentBlock title={t('owner.title')}>
            <div dir={dir} className='autom-page'>
                {!all.data ? (
                    <>
                        <PageHeading title={t('owner.title')} description={t('owner.about')} />
                        <Pending error={all.error} again={() => void all.refetch()} />
                    </>
                ) : view.page === 'edit' ? (
                    <Edit owned={all.data} ready={view.ready} onClose={() => setView({ page: 'list' })} />
                ) : (
                    <>
                        <PageHeading title={t('owner.title')} description={t('owner.about')} />
                        <div role='tablist' aria-label={t('owner.title')} className='autom-tabs'>
                            {tabs.map((one, place) => (
                                <button
                                    key={one}
                                    id={`autom-tab-${one}`}
                                    type='button'
                                    role='tab'
                                    aria-selected={tab === one}
                                    aria-controls='autom-panel'
                                    tabIndex={tab === one ? 0 : -1}
                                    onClick={() => setTab(one)}
                                    onKeyDown={(event) => {
                                        if (event.key !== 'ArrowRight' && event.key !== 'ArrowLeft') return;
                                        const next = tabs[(place + 1) % tabs.length]!;
                                        setTab(next, true);
                                        document.getElementById(`autom-tab-${next}`)?.focus();
                                    }}
                                >
                                    {t(`owner.tab_${one}`)}
                                </button>
                            ))}
                        </div>
                        <div id='autom-panel' role='tabpanel' aria-labelledby={`autom-tab-${tab}`} key={tab} className='autom-in'>
                            {tab === 'ready' ? <ReadyRules owned={all.data} onEdit={(ready) => setView({ page: 'edit', ready })} /> : <Idle owned={all.data} />}
                        </div>
                    </>
                )}
            </div>
        </PageContentBlock>
    );
}

function Edit({ owned, ready, onClose }: { owned: Owned; ready?: Ready; onClose: () => void }) {
    const { t } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const [first] = useState(() => ({ about: ready?.about ?? '', eggs: ready?.eggs ?? null, nodes: ready?.nodes ?? null, fresh: ready?.fresh ?? false }));
    const [wish, setWish] = useState(first);
    const change = (part: Partial<typeof wish>) => setWish((before) => ({ ...before, ...part }));
    const send = async (draft: Draft) => {
        const whole = { ...draft, ...wish, on: ready?.on ?? true };
        await (ready ? api.put(`/ready/${ready.id}`, whole) : api.post('/ready', whole));
        void queries.invalidateQueries({ queryKey: api.key('all') });
    };
    return (
        <Editor all={asAll(owned)} draft={ready} owner={{ title: t(ready ? 'owner.ready_edit' : 'owner.ready_new'), changed: JSON.stringify(wish) !== JSON.stringify(first), send, children: (
            <>
                <ReadyFields about={wish.about} fresh={wish.fresh} onChange={change} />
                <Card title={t('owner.for')} className='autom-part'>
                    <div className='autom-form'>
                        <Scope of='eggs' all={owned.eggs} picked={wish.eggs} onChange={(eggs) => change({ eggs })} />
                        <Scope of='nodes' all={owned.nodes} picked={wish.nodes} onChange={(nodes) => change({ nodes })} />
                    </div>
                </Card>
                {ready && ready.used > 0 && <p className='autom-quiet'>{t('owner.offered', { count: ready.used })}</p>}
                <p className='autom-quiet'>{t('owner.seen')}</p>
            </>
        ) }} onClose={onClose} />
    );
}
