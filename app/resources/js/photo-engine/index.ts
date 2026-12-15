/**
 * DokanPrint Photo Engine — public API used by the shop dashboard and the agent's counter
 * window (§3, §6.2). Photos are processed on the shop's PC; the customer's phone only
 * uploads them. It runs silently: callers only see progress.
 *
 * Never blocks an order: if the browser is too old, the models fail to load or a photo
 * takes too long, `process` resolves to null and the original photo is kept.
 */
import type { Progress } from './download';
import { DEFAULT_PATHS } from './models';
import type { ModelPaths } from './models';
import type { ProcessOptions } from './pipeline';
import type { EngineResult, PhotoParams, PresetRules } from './types';

export type { Progress } from './download';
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
/**
 * How long a photo waits for the precise model's first download (~114 MB). After that the
 * small model does the work, and the download goes on for the photos to come.
 */
export const PRECISE_PATIENCE_MS = 10 * 60_000;
/** A download that takes longer than this has died. */
export const PRECISE_INIT_TIMEOUT_MS = 2 * 60 * 60_000;
/** Its first photo also prepares the graphics card (~10 s on an old built-in one). */
export const PRECISE_TIMEOUT_MS = 60_000;

/**
 * The precise model takes up to ~4.3 GB of memory while it works (measured), more than a
 * 4 GB PC has. The browser tells the memory in rounded steps, 8 being the highest in some.
 */
export const PRECISE_MIN_MEMORY_GB = 8;
/** After the precise model hung or crashed here, it is not tried again for a week. */
const PRECISE_REST_MS = 7 * 24 * 60 * 60_000;
const PRECISE_FAILED_KEY = 'dokanprint-precise-failed-at';
/** The worker was replaced by one without the precise model while a photo was in it. */
const RESTARTED = 'restarted';
const CRASHED = 'worker crashed';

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

/** A phone or tablet: too weak, and too costly a download, for the precise model. */
export function isMobile(): boolean {
    return /Android|iPhone|iPad|Mobile/i.test(navigator.userAgent);
}

/** Whether this computer should get the precise model at all. Unknown memory counts as low. */
export function canRunPrecise(): boolean {
    const { deviceMemory = 0 } = navigator as Navigator & {
        deviceMemory?: number;
    };

    if (isMobile() || deviceMemory < PRECISE_MIN_MEMORY_GB) {
        return false;
    }

    try {
        const failedAt = Number(localStorage.getItem(PRECISE_FAILED_KEY));

        return !failedAt || Date.now() - failedAt > PRECISE_REST_MS;
    } catch {
        return true;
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
        precise: paths.precise && {
            ort: abs(paths.precise.ort),
            matting: abs(paths.precise.matting),
        },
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
    /** Settles when the precise model is ready, is not coming, or took too long to wait for. */
    private precise: Promise<unknown> = Promise.resolve();
    private preciseReady = false;
    private preciseGivenUp = false;
    private progress: Progress | null = null;
    private listeners = new Set<(p: Progress | null) => void>();

    constructor(private paths: ModelPaths = DEFAULT_PATHS) {}

    /** Follow the precise model's download; null = nothing is being downloaded. */
    onDownload(listener: (p: Progress | null) => void): () => void {
        this.listeners.add(listener);
        listener(this.progress);

        return () => this.listeners.delete(listener);
    }

    private tell(p: Progress | null) {
        this.progress = p;
        this.listeners.forEach((l) => l(p));
    }

    /** Start downloading models (call early, e.g. when the order board opens). */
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
            this.worker.onerror = () => this.failAll(new Error(CRASHED));
        } catch (e) {
            console.warn(
                '[photo-engine] worker did not start:',
                (e as Error).message,
            );

            return (this.ready = Promise.resolve(false));
        }

        const paths = absolutePaths(this.paths);
        const init = this.call('init', { paths }, INIT_TIMEOUT_MS);

        if (paths.precise && !this.preciseGivenUp && canRunPrecise()) {
            const worker = this.worker;
            const loaded = init
                .then(() =>
                    this.call(
                        'precise',
                        { paths: paths.precise },
                        PRECISE_INIT_TIMEOUT_MS,
                    ),
                )
                .then(
                    (r) => (r as { ready: boolean }).ready,
                    (e: Error) => {
                        console.warn(
                            '[photo-engine] precise model not loaded:',
                            e.message,
                        );

                        // It died while the model was being set up.
                        if (e.message === CRASHED && worker === this.worker) {
                            this.giveUpPrecise(e.message);
                        }

                        return false;
                    },
                )
                .then((ready) => {
                    // Not the answer of a worker that was replaced meanwhile.
                    if (worker === this.worker) {
                        this.preciseReady = ready;
                        this.tell(null);
                    }
                });
            this.precise = Promise.race([
                loaded,
                new Promise((r) => setTimeout(r, PRECISE_PATIENCE_MS)),
            ]);
        }

        this.ready = init.then(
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

        // Worth the wait: a photo done by the small model is not done again later.
        await this.precise;
        const precise = this.preciseReady;
        const worker = this.worker;
        const key = `p${++this.seq}`;

        try {
            const result = (await this.call(
                'process',
                {
                    key,
                    file,
                    preset: plain(preset),
                    options: plain(options),
                    precise,
                },
                precise ? PRECISE_TIMEOUT_MS : PROCESS_TIMEOUT_MS,
            )) as EngineResult;

            return { ...result, key };
        } catch (e) {
            const reason = (e as Error).message;

            if (precise && ['timeout', CRASHED, RESTARTED].includes(reason)) {
                // Another photo of the same worker may have done this already.
                if (worker === this.worker) {
                    this.giveUpPrecise(reason);
                }

                return this.process(file, preset, options);
            }

            console.warn(
                '[photo-engine] photo failed, using fallback:',
                reason,
            );
            // A timeout means this device is too slow: stop trying, so the rest of the
            // photos do not wait for nothing (§6.2 fallback).
            if (reason === 'timeout') {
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

    terminate(reason = 'terminated'): void {
        this.worker?.terminate();
        this.worker = null;
        this.ready = null;
        this.precise = Promise.resolve();
        this.preciseReady = false;
        this.tell(null);
        this.failAll(new Error(reason));
    }

    /** Too much for this computer: go on with the small model, and remember it for a while. */
    private giveUpPrecise(reason: string): void {
        console.warn(
            '[photo-engine] precise model is too much for this computer, using the small one:',
            reason,
        );
        this.preciseGivenUp = true;

        try {
            localStorage.setItem(PRECISE_FAILED_KEY, String(Date.now()));
        } catch {
            // Private window: remembered until the page is closed.
        }

        this.terminate(RESTARTED);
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

    private onMessage(data: {
        id?: number;
        result?: unknown;
        error?: string;
        progress?: Progress;
    }) {
        if (data.progress) {
            this.tell(data.progress);

            return;
        }

        if (data.id === undefined) {
            return;
        }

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
