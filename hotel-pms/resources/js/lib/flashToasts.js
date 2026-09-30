import { router } from '@inertiajs/react';
import { toast } from 'sonner';

// Guest pages show flash messages as inline banners (AuthCard) instead of toasts.
const BANNER_PAGES = [/^\/admin\/login\/?$/, /^\/admin\/forgot-password\/?$/, /^\/admin\/reset-password\//, /^\/admin\/invitation\//];

/**
 * Toast each flash message exactly once. Inertia fires `flash` on the initial page load, after
 * every visit that carries flash data and for client-side flashes, but not for deferred-prop
 * reloads, so a message is never shown twice while a repeated one (e.g. "Saved") still shows
 * every time. Flash data is kept out of browser history, so Back never replays a toast.
 * By the time the event fires Inertia has already updated the URL; sonner replays toasts raised
 * before its <Toaster> mounted.
 */
export function installFlashToasts() {
    return router.on('flash', (event) => {
        if (BANNER_PAGES.some((pattern) => pattern.test(window.location.pathname))) {
            return;
        }

        const { success, error, status } = event.detail.flash ?? {};

        if (success) {
            toast.success(success);
        }

        if (error) {
            toast.error(error);
        }

        if (status) {
            toast.info(status);
        }
    });
}
