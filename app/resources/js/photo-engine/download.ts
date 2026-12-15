/**
 * The precise model's file: ~114 MB, downloaded once per browser and reported as it comes
 * in. It is put into the cache here and not left to the service worker, which does not yet
 * control the page on a shop's very first visit.
 */

/** The service worker's cache (public/sw.js), so both use the same copy. */
const CACHE = 'dokanprint-engine-v2';

export interface Progress {
    loaded: number;
    /** 0 when the server does not say. */
    total: number;
}

async function openCache(): Promise<Cache | null> {
    try {
        return await caches.open(CACHE);
    } catch {
        // No cache here (private window, plain http): the file is simply fetched.
        return null;
    }
}

export async function fetchModel(
    url: string,
    onProgress: (p: Progress) => void,
): Promise<Uint8Array> {
    const cache = await openCache();
    const hit = await cache?.match(url);

    if (hit) {
        return new Uint8Array(await hit.arrayBuffer());
    }

    const res = await fetch(url);

    if (!res.ok || !res.body) {
        throw new Error(`model download failed (${res.status})`);
    }

    // A compressed answer gives its packed size, which says nothing about the bytes here.
    const total = res.headers.get('content-encoding')
        ? 0
        : Number(res.headers.get('content-length')) || 0;
    const reader = res.body.getReader();
    const chunks: Uint8Array<ArrayBuffer>[] = [];
    let loaded = 0;
    let told = 0;
    onProgress({ loaded, total });

    for (;;) {
        const { done, value } = await reader.read();

        if (done) {
            break;
        }

        chunks.push(value);
        loaded += value.length;

        if (Date.now() - told > 200) {
            told = Date.now();
            onProgress({ loaded, total });
        }
    }

    if (total && loaded < total) {
        throw new Error('model download was cut off');
    }

    onProgress({ loaded, total: total || loaded });
    const blob = new Blob(chunks);

    try {
        await cache?.put(url, new Response(blob));
    } catch {
        // The disk is full: it works now and is downloaded again next time.
    }

    return new Uint8Array(await blob.arrayBuffer());
}
