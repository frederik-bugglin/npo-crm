// Mona Sans with its weight and width axes, served with the app (no third-party font CDN, revDSG).
import '@fontsource-variable/mona-sans/wdth.css';
import '../css/app.css';

import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { type ComponentType, type Key } from 'react';
import { createRoot } from 'react-dom/client';
import { route as routeFn } from 'ziggy-js';
import { initializeTheme } from './hooks/use-appearance';
import { setzeRegion, type Region } from './lib/format';

declare global {
    const route: typeof routeFn;
}

const appName = import.meta.env.VITE_APP_NAME || 'npo-crm';

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) => resolvePageComponent(`./pages/${name}.tsx`, import.meta.glob('./pages/**/*.tsx')),
    setup({ el, App, props }) {
        const root = createRoot(el);

        // The region is set right before each page renders, so amounts follow a change in the settings at once.
        // Pages use no persistent layouts, so rendering the component directly is all the default did.
        root.render(
            <App {...props}>
                {({ Component, key, props: seite }: { Component: ComponentType; key: Key | null; props: Record<string, unknown> }) => {
                    setzeRegion(seite.region as Region | undefined);
                    return <Component key={key} {...seite} />;
                }}
            </App>,
        );
    },
    progress: {
        // Inertia writes this into its stylesheet, so a CSS variable follows the theme.
        color: 'var(--foreground)',
    },
});

// This will set light / dark mode on load...
initializeTheme();
