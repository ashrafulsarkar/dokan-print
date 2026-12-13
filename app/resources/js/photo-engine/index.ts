/**
 * DokanPrint Photo Engine — public API used by the customer page, the shop dashboard and
 * the agent's counter window (§3, §6.2). It runs silently: callers only see progress.
 *
 * Never blocks an order: if the browser is too old, the models fail to load or a photo
 * takes longer than 10 seconds, `process` resolves to null and the caller uploads the
 * original photo instead (server marks it auto_pending).
 */
import { DEFAULT_PATHS } from './models';
import type { ModelPaths } from './models';
import type { ProcessOptions } from './pipeline';
import type { EngineResult, PhotoParams, PresetRules } from './types';

export * from './types';
export { render, renderJpeg } from './render';
export { applyAdjustments, autoLevels } from './adjust';
export {
    computeCropBox,
    computeWarnings,
    levellingRotation,
    rotatePoint,
} from './geometry';

export const PROCESS_TIMEOUT_MS = 10_000;
export const INIT_TIMEOUT_MS = 25_000;

export type ClientResult = Omit<EngineResult, 'analysis'> & {
    key: string;
    analysis: EngineResult['analysis'];
};

export function isSupported(): boolean {
    return (
        typeof Worker !== 'undefined' &&
        typeof WebAssembly !== 'undefined' &&
        typeof OffscreenCanvas !== 'undefined' &&
        typeof createImageBitmap !== 'undefined'
    );
}

/**
 * In development the page (APP_URL) and the Vite dev server are different origins, and a
 * browser will not start a worker from another origin. There a same-origin blob worker
 * imports the real one, so the dashboard and customer page process photos in dev too.
 * The production build serves the worker from the app's own origin.
 */
function createWorker(): Worker {
    try {
        return new Worker(new URL('./worker.ts', import.meta.url), {
            type: 'module',
        });
    } catch (e) {
        if (!import.meta.env.DEV) {
            throw e;
        }

        // A variable, so the build does not copy worker.ts as a plain asset for this branch.
        const file = './worker.ts';
        const src = new URL(file, import.meta.url).href;
        const blob = new Blob([`import ${JSON.stringify(src)};`], {
            type: 'text/javascript',
        });

        return new Worker(URL.createObjectURL(blob), { type: 'module' });
    }
}

/** Model URLs resolved against the page, so a worker served from elsewhere (dev) loads them from the app. */
function absolutePaths(paths: ModelPaths): ModelPaths {
    const abs = (p: string) => new URL(p, location.href).href;

    return {
        ...paths,
        wasmBase: abs(paths.wasmBase),
        faceModel: abs(paths.faceModel),
        segmenterModel: abs(paths.segmenterModel),
    };
}

export class PhotoEngine {
    private worker: Worker | null = null;
    private seq = 0;
    private pending = new Map<
        number,
        { resolve: (v: unknown) => void; reject: (e: Error) => void }
    >();
    private ready: Promise<boolean> | null = null;

    constructor(private paths: ModelPaths = DEFAULT_PATHS) {}

    /** Start downloading models (call early, e.g. when "ছবি" is tapped). */
    warmUp(): Promise<boolean> {
        if (this.ready) {
            return this.ready;
        }

        if (!isSupported()) {
            return (this.ready = Promise.resolve(false));
        }

        try {
            this.worker = createWorker();
            this.worker.onmessage = (e) => this.onMessage(e.data);
            this.worker.onerror = () =>
                this.failAll(new Error('worker crashed'));
        } catch (e) {
            console.warn(
                '[photo-engine] worker did not start:',
                (e as Error).message,
            );

            return (this.ready = Promise.resolve(false));
        }

        this.ready = this.call(
            'init',
            { paths: absolutePaths(this.paths) },
            INIT_TIMEOUT_MS,
        ).then(
            () => true,
            (e: Error) => {
                console.warn(
                    '[photo-engine] unavailable, using fallback:',
                    e.message,
                );

                return false;
            },
        );

        return this.ready;
    }

    /** Process one photo; null means "use the fallback" (upload the original). */
    async process(
        file: Blob,
        preset: PresetRules,
        options: ProcessOptions = {},
    ): Promise<ClientResult | null> {
        if (!(await this.warmUp())) {
            return null;
        }

        const key = `p${++this.seq}`;

        try {
            const result = (await this.call(
                'process',
                { key, file, preset: plain(preset), options: plain(options) },
                PROCESS_TIMEOUT_MS,
            )) as EngineResult;

            return { ...result, key };
        } catch (e) {
            console.warn(
                '[photo-engine] photo failed, using fallback:',
                (e as Error).message,
            );
            // A photo that takes >10 s means this device is too slow: stop trying, so the
            // rest of the photos go up as originals straight away (§6.2 fallback).
            if (e instanceof Error && e.message === 'timeout') {
                this.terminate();
                this.ready = Promise.resolve(false);
            }

            return null;
        }
    }

    /** Re-render a processed photo for another preset or edited parameters. */
    async rerender(
        key: string,
        preset: PresetRules,
        options: ProcessOptions = {},
        params?: Partial<PhotoParams>,
    ): Promise<ClientResult | null> {
        try {
            const result = (await this.call(
                'rerender',
                {
                    key,
                    preset: plain(preset),
                    options: plain(options),
                    params: params ? plain(params) : undefined,
                },
                PROCESS_TIMEOUT_MS,
            )) as EngineResult;

            return { ...result, key };
        } catch {
            return null;
        }
    }

    forget(key: string): void {
        void this.call('forget', { key }, 2000).catch(() => undefined);
    }

    terminate(): void {
        this.worker?.terminate();
        this.worker = null;
        this.ready = null;
        this.failAll(new Error('terminated'));
    }

    private call(
        type: string,
        payload: Record<string, unknown>,
        timeout: number,
    ): Promise<unknown> {
        if (!this.worker) {
            return Promise.reject(new Error('no worker'));
        }

        const id = ++this.seq;

        return new Promise((resolve, reject) => {
            const timer = setTimeout(() => {
                this.pending.delete(id);
                reject(new Error('timeout'));
            }, timeout);

            this.pending.set(id, {
                resolve: (v) => (clearTimeout(timer), resolve(v)),
                reject: (e) => (clearTimeout(timer), reject(e)),
            });
            this.worker!.postMessage({ id, type, ...payload });
        });
    }

    private onMessage(data: { id: number; result?: unknown; error?: string }) {
        const p = this.pending.get(data.id);
        if (!p) {
            return;
        }
        this.pending.delete(data.id);
        if (data.error) {
            p.reject(new Error(data.error));
        } else {
            p.resolve(data.result);
        }
    }

    private failAll(error: Error) {
        this.pending.forEach((p) => p.reject(error));
        this.pending.clear();
    }
}

/** Vue reactive proxies cannot be posted to a worker; send plain copies. */
function plain<T>(value: T): T {
    return JSON.parse(JSON.stringify(value)) as T;
}

let shared: PhotoEngine | null = null;

/** One engine per page. */
export function photoEngine(): PhotoEngine {
    return (shared ??= new PhotoEngine());
}
