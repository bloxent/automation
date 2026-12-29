import './styles.css';
import { definePterodactylExtension, useCurrentServer } from '@pterodactyl/sdk';
import { lazy, Suspense } from 'react';
import { useOpen, useSaid } from './plans';
import type { Rest } from './api';
import { named } from './named';

const Keep = lazy(() => import('./Stay').then(({ Warned }) => ({ default: Warned })));

/** Above the console, only while this server is about to be stopped because nobody uses it. It comes with the panel's own answer. */
function Ending() {
    const uuid = useCurrentServer()?.attributes.uuid;
    const rest = useSaid<{ rest: Rest }>('automation', uuid)?.rest;
    return rest?.at ? (
        <Suspense fallback={null}>
            <Keep rest={rest} />
        </Suspense>
    ) : null;
}

export default definePterodactylExtension({
    setup({ screens, slots }) {
        screens.register('main', named(() => import('./Page')), { visible: ({ server }) => useOpen('automation', server) });
        screens.register('owner', named(() => import('./owner/Page')));
        slots.register('server.console.before', Ending);
    },
});
