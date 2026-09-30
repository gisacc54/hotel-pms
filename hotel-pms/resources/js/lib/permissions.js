import { usePage } from '@inertiajs/react';

// Hides UI the user cannot use. This is a convenience only: the server authorises every
// action itself (CLAUDE.md rule 7). Permission strings are App\Enums\Permission values.
export function useCan() {
    const permissions = usePage().props.auth?.permissions ?? [];

    return (permission) => !permission || permissions.includes(permission);
}
