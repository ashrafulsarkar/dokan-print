/**
 * Upload a file in 2 MB chunks (§3.1-5) with retries and exponential backoff, so weak
 * mobile connections do not restart from zero. Extra files (mask, final, thumb) and
 * fields go with the last chunk (§13.2).
 */
export interface ChunkedUploadOptions {
    url: string;
    file: Blob;
    name: string;
    kind: 'photo' | 'document';
    chunkBytes: number;
    extras?: Record<string, Blob | string | number | null | undefined>;
    headers?: Record<string, string>;
    onProgress?: (fraction: number) => void;
    signal?: AbortSignal;
    maxRetries?: number;
}

export interface UploadResponse {
    upload_id: string;
    received: number;
    complete: boolean;
    page_count?: number | null;
}

export class UploadError extends Error {
    constructor(
        message: string,
        public status: number,
        public errors: Record<string, string[]> = {},
    ) {
        super(message);
    }
}

export async function chunkedUpload(
    o: ChunkedUploadOptions,
): Promise<UploadResponse> {
    const total = Math.max(1, Math.ceil(o.file.size / o.chunkBytes));
    let uploadId: string | null = null;
    let last: UploadResponse | null = null;

    for (let index = 0; index < total; index++) {
        const form = new FormData();
        const chunk = o.file.slice(
            index * o.chunkBytes,
            Math.min(o.file.size, (index + 1) * o.chunkBytes),
        );

        if (uploadId) {
            form.append('upload_id', uploadId);
        } else {
            form.append('kind', o.kind);
            form.append('name', o.name);
            form.append('size', String(o.file.size));
            form.append('total_chunks', String(total));
        }

        form.append('chunk_index', String(index));
        form.append('chunk', chunk, 'chunk');

        if (index === total - 1) {
            for (const [key, value] of Object.entries(o.extras ?? {})) {
                if (value instanceof Blob) {
                    form.append(key, value, key);
                } else if (value !== null && value !== undefined) {
                    form.append(key, String(value));
                }
            }
        }

        last = await sendWithRetry(o, form, (f) =>
            o.onProgress?.((index + f) / total),
        );
        uploadId = last.upload_id;
    }

    o.onProgress?.(1);

    return last!;
}

async function sendWithRetry(
    o: ChunkedUploadOptions,
    form: FormData,
    onPart: (f: number) => void,
): Promise<UploadResponse> {
    const retries = o.maxRetries ?? 6;

    for (let attempt = 0; ; attempt++) {
        try {
            return await send(o, form, onPart);
        } catch (e) {
            const status = e instanceof UploadError ? e.status : 0;
            const retryable = status === 0 || status === 429 || status >= 500;

            if (!retryable || attempt >= retries || o.signal?.aborted) {
                throw e;
            }

            await new Promise((r) =>
                setTimeout(r, Math.min(15000, 600 * 2 ** attempt)),
            );
        }
    }
}

function send(
    o: ChunkedUploadOptions,
    form: FormData,
    onPart: (f: number) => void,
): Promise<UploadResponse> {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', o.url);
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        const token = csrfToken();
        if (token) {
            xhr.setRequestHeader('X-XSRF-TOKEN', token);
        }
        for (const [k, v] of Object.entries(o.headers ?? {})) {
            xhr.setRequestHeader(k, v);
        }

        xhr.upload.onprogress = (e) =>
            e.lengthComputable && onPart(e.loaded / e.total);
        xhr.onload = () => {
            let body: {
                message?: string;
                errors?: Record<string, string[]>;
            } & Partial<UploadResponse> = {};
            try {
                body = JSON.parse(xhr.responseText || '{}');
            } catch {
                /* ignore */
            }

            if (xhr.status >= 200 && xhr.status < 300) {
                resolve(body as UploadResponse);
            } else {
                const first = body.errors
                    ? Object.values(body.errors)[0]?.[0]
                    : undefined;
                reject(
                    new UploadError(
                        first ?? body.message ?? `HTTP ${xhr.status}`,
                        xhr.status,
                        body.errors,
                    ),
                );
            }
        };
        xhr.onerror = () => reject(new UploadError('network', 0));
        xhr.ontimeout = () => reject(new UploadError('timeout', 0));
        xhr.timeout = 120000;
        o.signal?.addEventListener('abort', () => xhr.abort());
        xhr.send(form);
    });
}

/** Laravel's XSRF cookie (set on every web response). */
export function csrfToken(): string | null {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : null;
}

/** JSON POST with CSRF, for the customer AJAX endpoints. */
export async function postJson<T>(url: string, body: unknown): Promise<T> {
    const res = await fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': csrfToken() ?? '',
        },
        credentials: 'same-origin',
        body: JSON.stringify(body),
    });
    const data = await res.json().catch(() => ({}));

    if (!res.ok) {
        const first = data.errors
            ? (Object.values(data.errors)[0] as string[])?.[0]
            : undefined;
        throw new UploadError(
            first ?? data.message ?? `HTTP ${res.status}`,
            res.status,
            data.errors ?? {},
        );
    }

    return data as T;
}
