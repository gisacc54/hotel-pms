// JSON requests for the few endpoints that are not Inertia visits (live quote, guest search,
// revealing an ID number). Sends the CSRF token from the page's meta tag.

const csrf = () => window.document.querySelector('meta[name="csrf-token"]')?.content ?? '';

async function request(method, url, body) {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(body !== undefined ? { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() } : {}),
        },
        body: body !== undefined ? JSON.stringify(body) : undefined,
    });
    const data = await response.json().catch(() => ({}));

    return { ok: response.ok, status: response.status, data };
}

export const getJson = (url) => request('GET', url);
export const postJson = (url, body = {}) => request('POST', url, body);
