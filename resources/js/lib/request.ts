/** Sends JSON in the background and gives back the answer, whatever its status. */
export async function sendJson<T = unknown>(
    method: 'POST' | 'PUT',
    url: string,
    body: unknown,
    /** Lets the request finish after the page has closed. */
    keepalive = false,
): Promise<{ status: number; data: T }> {
    const token = document.cookie
        .split('; ')
        .find((part) => part.startsWith('XSRF-TOKEN='))
        ?.slice(11);
    const response = await fetch(url, {
        method,
        keepalive,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(token ?? ''),
        },
        body: JSON.stringify(body),
    });

    return {
        status: response.status,
        data: (await response.json().catch(() => null)) as T,
    };
}
