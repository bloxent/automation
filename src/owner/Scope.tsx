import { Input } from '@pterodactyl/sdk';
import { useState } from 'react';
import { Picks } from '../ui';
import { useWords } from '../words';
import type { Choice } from './api';

/** For all, or for some that are ticked. */
export function Scope({ of, all, picked, onChange }: { of: 'eggs' | 'nodes'; all: Choice[]; picked: number[] | null; onChange: (picked: number[] | null) => void }) {
    const { t, locale } = useWords();
    const [word, setWord] = useState('');
    // What was ticked when this opened stands first; ticking does not move anything.
    const [first] = useState(() => new Set(picked));
    const seen = [...all.filter((one) => first.has(one.id)), ...all.filter((one) => !first.has(one.id))].filter((one) => `${one.name} ${one.of ?? ''}`.toLocaleLowerCase(locale).includes(word.trim().toLocaleLowerCase(locale)));
    return (
        <div className='autom-form'>
            <p className='autom-label'>{t(`owner.${of}`)}</p>
            <Picks one label={t(`owner.${of}`)} picked={[picked === null ? 0 : 1]} options={[{ value: 0, label: t(`owner.${of}_all`) }, { value: 1, label: t(`owner.${of}_some`) }]} onPick={(some) => onChange(some ? (picked ?? []) : null)} />
            {picked !== null && (
                <>
                    {all.length > 8 && <Input type='search' aria-label={t('owner.search')} placeholder={t('owner.search')} value={word} onChange={(event) => setWord(event.target.value)} />}
                    <ul className='autom-long autom-choose autom-choose-short' tabIndex={0} aria-label={t(`owner.${of}`)}>
                        {seen.map((one) => (
                            <li key={one.id}>
                                <label>
                                    <input type='checkbox' checked={picked.includes(one.id)} onChange={() => onChange(picked.includes(one.id) ? picked.filter((id) => id !== one.id) : [...picked, one.id])} />
                                    <bdi>{one.name}</bdi>
                                    {one.of && (
                                        <span className='autom-quiet'>
                                            <bdi>{one.of}</bdi>
                                        </span>
                                    )}
                                </label>
                            </li>
                        ))}
                    </ul>
                </>
            )}
        </div>
    );
}

/** "Paper and Forge, on all nodes". */
export function useScope() {
    const { t, locale } = useWords();
    const names = (all: Choice[], picked: number[]) => {
        const list = all.filter((one) => picked.includes(one.id)).map((one) => one.name);
        return new Intl.ListFormat(locale).format(list.length > 3 ? [...list.slice(0, 3), t('owner.others', { count: list.length - 3 })] : list);
    };
    return ({ eggs, nodes }: { eggs: number[] | null; nodes: number[] | null }, all: { eggs: Choice[]; nodes: Choice[] }) =>
        eggs === null && nodes === null ? t('owner.for_all') : [eggs === null ? t('owner.eggs_all') : names(all.eggs, eggs), ...(nodes === null ? [] : [names(all.nodes, nodes)])].join(t('comma'));
}
