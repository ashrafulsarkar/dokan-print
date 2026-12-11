import { csrfToken } from '@/lib/chunkedUpload';

/**
 * POST multipart data to a dashboard endpoint that answers with a redirect (Inertia style)
 * without following it. Used for photo results, which carry files and run in the
 * background while the shop keeps working.
 */
export async function formPost(
    url: string,
    data: Record<string, Blob | string | number | boolean | null | undefined>,
): Promise<void> {
    const form = new FormData();

    for (const [key, value] of Object.entries(data)) {
        if (value instanceof Blob) {
            form.append(key, value, key);
        } else if (value !== null && value !== undefined) {
            form.append(
                key,
                typeof value === 'boolean'
                    ? value
                        ? '1'
                        : '0'
                    : String(value),
            );
        }
    }

    const res = await fetch(url, {
        method: 'POST',
        body: form,
        credentials: 'same-origin',
        redirect: 'manual',
        headers: {
            Accept: 'application/json',
            'X-XSRF-TOKEN': csrfToken() ?? '',
            'X-Requested-With': 'XMLHttpRequest',
        },
    });

    if (res.type !== 'opaqueredirect' && !res.ok) {
        throw new Error(`HTTP ${res.status}`);
    }
}
