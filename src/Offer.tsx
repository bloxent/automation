import { Button, toast } from '@pterodactyl/sdk';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useApi, type Published, type Rule } from './api';
import { Outline } from './Outline';
import { Box, Risk, Wrong } from './ui';
import { apart, useWords } from './words';

/** The owner changed a ready rule that is used here. Nothing changes before somebody says so. */
export function Offer({ rule, ready, onClose }: { rule: Rule; ready: Published; onClose: () => void }) {
    const { t } = useWords();
    const api = useApi();
    const queries = useQueryClient();
    const answer = useMutation({
        mutationFn: (take: boolean) => api.put(`/rules/${rule.id}/ready`, { take, version: ready.version }),
        onSuccess: (_, take) => {
            toast.success(t(take ? 'offer.taken' : 'offer.kept'));
            onClose();
        },
        onSettled: () => queries.invalidateQueries({ queryKey: api.key('all') }),
    });
    return (
        <Box open onClose={onClose} title={t('offer.title', { name: apart(ready.name) })} description={t('offer.about')}>
            <div className='autom-form'>
                <section>
                    <h3 className='autom-label'>{t('offer.new')}</h3>
                    <Outline rule={ready} />
                </section>
                <section>
                    <h3 className='autom-label'>{t('offer.old')}</h3>
                    <Outline rule={rule} />
                </section>
                {rule.ready?.own && <Risk>{t('offer.own')}</Risk>}
                <Wrong error={answer.error} />
                <div className='autom-ends'>
                    <Button isSecondary color='grey' isLoading={answer.isPending && answer.variables === false} onClick={() => answer.mutate(false)}>
                        {t('offer.keep')}
                    </Button>
                    <Button isLoading={answer.isPending && answer.variables} onClick={() => answer.mutate(true)}>
                        {t('offer.take')}
                    </Button>
                </div>
            </div>
        </Box>
    );
}
