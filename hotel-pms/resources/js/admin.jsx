import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { Toaster } from 'sonner';
import { installFlashToasts } from './lib/flashToasts';

// config('app.name'), rendered into admin.blade.php, so renaming the app needs no rebuild.
const appName = document.querySelector('meta[name="application-name"]')?.content || 'Hotel PMS';

// Subscribed before the app boots so the first page's flash (e.g. right after logging in) is not missed.
installFlashToasts();

createInertiaApp({
    title: (title) => (title ? `${title} | ${appName}` : appName),
    resolve: (name) => resolvePageComponent(`./Pages/${name}.jsx`, import.meta.glob('./Pages/**/*.jsx')),
    setup({ el, App, props }) {
        createRoot(el).render(
            <>
                <Toaster richColors position="top-center" toastOptions={{ style: { fontFamily: 'var(--f-sans)' } }} />
                <App {...props} />
            </>,
        );
    },
    progress: {
        color: '#1E3A8A',
    },
});
