/**
 * JSON calls to Fortify's endpoints. Laravel sets the XSRF-TOKEN cookie; it is
 * echoed in a header so the request passes CSRF protection.
 */
function xsrfToken(): string {
    const match = document.cookie.split('; ').find((row) => row.startsWith('XSRF-TOKEN='));

    return match === undefined ? '' : decodeURIComponent(match.slice('XSRF-TOKEN='.length));
}

export async function sendJson(
    method: 'GET' | 'POST' | 'PUT' | 'DELETE',
    url: string,
    body?: Record<string, string>,
    options: { keepalive?: boolean } = {},
): Promise<Response> {
    return fetch(url, {
        method,
        keepalive: options.keepalive ?? false,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: body === undefined ? undefined : JSON.stringify(body),
    });
}
