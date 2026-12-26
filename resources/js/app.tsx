import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import type { ComponentType } from 'react';
import { watchInstall } from './app/install';

const pages = import.meta.glob<{ default: ComponentType }>('./pages/**/*.tsx');

watchInstall();

void createInertiaApp({
    title: (title) => (title ? `${title} · PakkaBill` : 'PakkaBill'),
    resolve: async (name) => {
        const load = pages[`./pages/${name}.tsx`];
        if (!load) throw new Error(`Page not found: ${name}`);
        return (await load()).default;
    },
    setup({ el, App, props }) {
        if (el) createRoot(el).render(<App {...props} />);
    },
    progress: { color: '#4131d6' },
});
