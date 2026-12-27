import { Button, bytesToString, Input, Select, Switch, TextArea } from '@pterodactyl/sdk';
import { useMutation } from '@tanstack/react-query';
import { Trash2 } from 'lucide-react';
import { rightsOf, useApi, type All, type Header, type OldFiles, type Step, type StepType } from './api';
import { Conditions } from './conditions';
import { Field, Picks, Plain, useEmpty, Wrong } from './ui';
import { apart, exactly, span, useWords } from './words';

type Of<T extends StepType> = Extract<Step, { type: T }>;

/** What one kind of step asks for. */
export function StepFields({ step, all, others, before, onChange }: { step: Step; all: All; before: boolean; others: All['rules']; onChange: (step: Step) => void }) {
    const { t, locale } = useWords();
    const empty = useEmpty('text' in step ? (step.text ?? '') : '');
    const file = (label: string, name: 'path' | 'from' | 'to', value: string, help?: string) => (
        <Field label={label} help={help}>{(id, about) => <Input id={id} aria-describedby={about} className='autom-code' dir='ltr' spellCheck={false} autoCapitalize='off' maxLength={400} value={value} onChange={(event) => onChange({ ...step, [name]: event.target.value } as Step)} />}</Field>
    );
    switch (step.type) {
        case 'command':
            return <Field wide label={t('fields.command')} help={t('hints.command')} wrong={empty.wrong}>{(id, about) => <Input {...empty.props} id={id} aria-describedby={about} className='autom-code' dir='ltr' spellCheck={false} autoCapitalize='off' maxLength={500} value={step.text} onChange={(event) => onChange({ ...step, text: event.target.value })} />}</Field>;
        case 'message':
            return (
                <>
                    <Field wide label={t('fields.message')} wrong={empty.wrong}>{(id) => <Input {...empty.props} id={id} maxLength={300} value={step.text} onChange={(event) => onChange({ ...step, text: event.target.value })} />}</Field>
                    <How value={step.with} onChange={(text) => onChange({ ...step, with: text })} />
                </>
            );
        case 'start':
            return <p className='autom-quiet'>{t('hints.start')}</p>;
        case 'stop':
        case 'restart': {
            const warns = all.rights.includes('control.console');
            return (
                <>
                    <div className='autom-fields'>
                        <Field label={t('fields.ahead')}>
                            {(id) => (
                                <Select
                                    id={id}
                                    value={step.ahead}
                                    options={[0, ...(warns ? [1, 5, 10, 15, 30] : [])].map((minutes) => ({ value: minutes, label: minutes ? span(minutes * 60, locale) : t('fields.at_once') }))}
                                    onChange={(ahead) => onChange({ ...step, ahead: Number(ahead), text: step.text || t(`texts.${step.type}`), with: step.with || 'say {text}' })}
                                />
                            )}
                        </Field>
                        {step.ahead > 0 && <Field wide label={t('fields.message')} help={t('hints.countdown')} wrong={empty.wrong}>{(id, about) => <Input {...empty.props} id={id} aria-describedby={about} maxLength={300} value={step.text ?? ''} onChange={(event) => onChange({ ...step, text: event.target.value })} />}</Field>}
                    </div>
                    {step.ahead > 0 && <How value={step.with ?? ''} onChange={(text) => onChange({ ...step, with: text })} />}
                    {step.type === 'restart' && <p className='autom-quiet'>{t('hints.restart')}</p>}
                </>
            );
        }
        case 'backup':
            return (
                <>
                    <p className='autom-quiet'>{t('hints.backup')}</p>
                    <Switch label={t('fields.room')} description={t('hints.room')} disabled={!step.room && !all.rights.includes('backup.delete')} checked={step.room} onChange={(room) => onChange({ ...step, room })} />
                </>
            );
        case 'files':
            return <Files step={step} may={rightsOf(step).every((right) => all.rights.includes(right))} onChange={onChange} />;
        case 'web':
            return (
                <>
                    <Field wide label={t('fields.url')} help={t('hints.url')}>{(id, about) => <Input id={id} aria-describedby={about} type='url' dir='ltr' placeholder='https://' maxLength={1000} value={step.url} onChange={(event) => onChange({ ...step, url: event.target.value })} />}</Field>
                    <Picks one label={t('fields.method')} picked={[step.method]} options={(['POST', 'GET', 'PUT', 'PATCH', 'DELETE'] as const).map((value) => ({ value, label: value === 'POST' || value === 'GET' ? t(`fields.${value.toLowerCase()}`) : value }))} onPick={(method) => onChange({ ...step, method, ...(method === 'GET' ? {} : { form: step.form ?? 'json' }) })} />
                    {step.method !== 'GET' && (
                        <>
                            <Picks one label={t('fields.form')} picked={[step.form ?? 'json']} options={(['json', 'free'] as const).map((value) => ({ value, label: t(`fields.form_${value}`) }))} onPick={(form) => onChange({ ...step, form })} />
                            <Field wide label={t(step.form === 'free' ? 'fields.body_free' : 'fields.body')} help={t(step.form === 'free' ? 'hints.body_free' : 'hints.body')}>{(id, about) => <TextArea id={id} aria-describedby={about} className='autom-code' dir='ltr' spellCheck={false} rows={4} maxLength={10000} placeholder={step.form === 'free' ? 'server={server}&rule={rule}' : '{"content": "{server}: {rule}"}'} value={step.body ?? ''} onChange={(event) => onChange({ ...step, body: event.target.value })} />}</Field>
                        </>
                    )}
                    <Headers all={step.headers ?? []} onChange={(headers) => onChange({ ...step, headers })} />
                </>
            );
        case 'mail':
            return (
                <>
                    <Field label={t('fields.to_whom')}>{(id) => <Select id={id} value={step.to ?? 'me'} options={(['me', 'owner'] as const).map((value) => ({ value, label: t(`fields.to_${value}`) }))} onChange={(to) => onChange({ ...step, to: to === 'owner' ? 'owner' : 'me' })} />}</Field>
                    <Field wide label={t('fields.mail')} help={t(all.bot ? 'hints.mail_zrzur' : 'hints.mail')} wrong={empty.wrong}>{(id, about) => <TextArea {...empty.props} id={id} aria-describedby={about} rows={3} maxLength={1000} value={step.text} onChange={(event) => onChange({ ...step, text: event.target.value })} />}</Field>
                </>
            );
        case 'wait':
            return (
                <div className='autom-fields'>
                    <Field label={t('fields.wait')}>{(id) => <Select id={id} value={step.seconds} options={[...new Set([10, 30, 60, 120, 300, 600, 900, 1800, 3600, 7200, step.seconds])].sort((a, b) => a - b).map((seconds) => ({ value: seconds, label: span(seconds, locale) }))} onChange={(seconds) => onChange({ ...step, seconds: Number(seconds) })} />}</Field>
                </div>
            );
        case 'await':
            return (
                <>
                    <p className='autom-quiet'>{t('hints.await')}</p>
                    <Conditions all={all} before={before} match={step.match} check={step.if} onChange={(match, check) => onChange({ ...step, match, if: check })} />
                    <div className='autom-fields'>
                        <Field label={t('fields.at_most')}>{(id) => <Select id={id} value={step.minutes} options={[...new Set([1, 5, 10, 15, 30, 60, 120, 240, step.minutes])].sort((a, b) => a - b).map((value) => ({ value, label: span(value * 60, locale) }))} onChange={(minutes) => onChange({ ...step, minutes: Number(minutes) })} />}</Field>
                    </div>
                </>
            );
        case 'branch':
            return null;
        case 'write':
            return (
                <>
                    <div className='autom-fields'>
                        {file(t('fields.path'), 'path', step.path, t('hints.dated'))}
                        <Field label={t('fields.how')}>{(id) => <Select id={id} value={step.how} options={(['new', 'add'] as const).map((value) => ({ value, label: t(`fields.how_${value}`) }))} onChange={(how) => onChange({ ...step, how: how === 'add' ? 'add' : 'new', ...(how === 'add' ? { again: undefined } : {}) })} />}</Field>
                    </div>
                    <Field wide label={t('fields.text')} help={t('hints.write')}>{(id, about) => <TextArea id={id} aria-describedby={about} className='autom-code' dir='ltr' spellCheck={false} rows={5} maxLength={10000} value={step.text} onChange={(event) => onChange({ ...step, text: event.target.value })} />}</Field>
                </>
            );
        case 'copy':
        case 'move':
            return (
                <>
                    <div className='autom-fields'>
                        {file(t(step.type === 'copy' ? 'fields.file_from' : 'fields.any_from'), 'from', step.from)}
                        {file(t('fields.file_to'), 'to', step.to, t('hints.dated'))}
                    </div>
                    <Switch label={t('fields.replace')} description={t('hints.replace')} disabled={step.there !== 'replace' && !all.rights.includes('file.delete')} checked={step.there === 'replace'} onChange={(on) => onChange({ ...step, there: on ? 'replace' : 'stop' })} />
                    {step.type === 'copy' && <p className='autom-quiet'>{t('hints.copy')}</p>}
                </>
            );
        case 'upgrade':
            return (
                <>
                    <Picks one label={t('fields.upgrade')} picked={[step.to]} options={(['build', 'version'] as const).map((value) => ({ value, label: t(`pick.of_${value}`) }))} onPick={(to) => onChange({ ...step, to })} />
                    <p className='autom-quiet'>{t(`hints.upgrade_${step.to}`)}</p>
                </>
            );
        case 'rule':
            return <Field wide label={t('fields.rule')} help={t('hints.rule')}>{(id, about) => <Select id={id} aria-describedby={about} value={step.rule} options={others.map((rule) => ({ value: rule.id, label: rule.name }))} onChange={(rule) => onChange({ ...step, rule: Number(rule) })} />}</Field>;
    }
}

/** Lines that go along with a request, such as a key of a service. */
function Headers({ all, onChange }: { all: Header[]; onChange: (all: Header[] | undefined) => void }) {
    const { t } = useWords();
    const set = (next: Header[]) => onChange(next.length ? next : undefined);
    return (
        <details className='autom-how' open={all.length > 0 || undefined}>
            <summary>{t('fields.headers')}</summary>
            <div className='autom-form'>
                {all.map((one, place) => (
                    <div key={place} className='autom-header'>
                        <Input aria-label={t('fields.header_name', { number: place + 1 })} placeholder='Authorization' className='autom-code' dir='ltr' spellCheck={false} autoCapitalize='off' maxLength={60} value={one.name} onChange={(event) => set(all.map((each, other) => (other === place ? { ...each, name: event.target.value } : each)))} />
                        <Input aria-label={t('fields.header_value', { number: place + 1 })} className='autom-code' dir='ltr' spellCheck={false} autoCapitalize='off' maxLength={1000} value={one.value} onChange={(event) => set(all.map((each, other) => (other === place ? { ...each, value: event.target.value } : each)))} />
                        <Plain label={t('fields.header_away', { number: place + 1 })} onClick={() => set(all.filter((_, other) => other !== place))}>
                            <Trash2 aria-hidden />
                        </Plain>
                    </div>
                ))}
                {all.length < 10 && (
                    <button type='button' className='autom-link autom-add-link' onClick={() => set([...all, { name: '', value: '' }])}>
                        {t('fields.header_more')}
                    </button>
                )}
                <p className='autom-quiet'>{t('hints.headers')}</p>
            </div>
        </details>
    );
}

/** Games say things in different ways; most take "say". */
function How({ value, onChange }: { value: string; onChange: (value: string) => void }) {
    const { t } = useWords();
    return (
        <details className='autom-how'>
            <summary>{t('fields.with')}</summary>
            <Field label={t('fields.with_command')} help={t('hints.with')}>{(id, about) => <Input id={id} aria-describedby={about} className='autom-code' dir='ltr' spellCheck={false} maxLength={100} value={value} onChange={(event) => onChange(event.target.value)} />}</Field>
        </details>
    );
}

function Files({ step, may, onChange }: { step: Of<'files'>; may: boolean; onChange: (step: Step) => void }) {
    const { t, locale } = useWords();
    const api = useApi();
    const look = useMutation({ mutationFn: () => api.post<OldFiles>('/files', { step }) });
    const change = (part: Partial<Of<'files'>>) => {
        look.reset();
        onChange({ ...step, ...part });
    };
    const number = (text: string, least: number, most: number) => Math.min(most, Math.max(least, Math.trunc(Number(text)) || least));
    return (
        <>
            <div className='autom-fields'>
                <Field label={t('fields.folder')}>{(id) => <Input id={id} className='autom-code' dir='ltr' spellCheck={false} maxLength={200} value={step.folder} onChange={(event) => change({ folder: event.target.value })} />}</Field>
                <Field label={t('fields.pattern')} help={t('hints.pattern')}>{(id, about) => <Input id={id} aria-describedby={about} className='autom-code' dir='ltr' spellCheck={false} maxLength={100} value={step.pattern} onChange={(event) => change({ pattern: event.target.value })} />}</Field>
                <Field label={t('fields.days')}>{(id) => <Input id={id} type='number' inputMode='numeric' min={1} max={3650} defaultValue={step.days} onChange={(event) => change({ days: number(event.target.value, 1, 3650) })} />}</Field>
                <Field label={t('fields.keep')}>{(id) => <Input id={id} type='number' inputMode='numeric' min={0} max={1000} defaultValue={step.keep} onChange={(event) => change({ keep: number(event.target.value, 0, 1000) })} />}</Field>
            </div>
            {may && !api.owner && (
                <div>
                    <Button size='small' isSecondary color='grey' isLoading={look.isPending} onClick={() => look.mutate()}>
                        {t('files.look')}
                    </Button>
                </div>
            )}
            <Wrong error={look.error} />
            {look.data && (
                <div className='autom-in' aria-live='polite'>
                    <p className='autom-quiet'>{look.data.files.length ? t('try.files', { count: look.data.files.length, size: apart(bytesToString(look.data.files.reduce((sum, file) => sum + file.size, 0))) }) : t('notes.no_files')}</p>
                    {look.data.files.length > 0 && (
                        <ul className='autom-names autom-long' tabIndex={0} aria-label={t('files.found')}>
                            {look.data.files.map((file) => (
                                <li key={file.name}>
                                    <bdi>{file.name}</bdi>
                                    <span className='autom-quiet'>{exactly(file.changed, locale)}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                    {look.data.more > 0 && <p className='autom-quiet'>{t('files.more', { count: look.data.more })}</p>}
                </div>
            )}
        </>
    );
}
