import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';
import { canRunPrecise, PhotoEngine, PRECISE_TIMEOUT_MS } from '../index';
import type { PresetRules, Progress } from '../index';

type Message = { id: number; type: string; precise?: boolean };

/** Stands in for worker.ts: the precise model loads, then hangs on every photo. */
class FakeWorker {
    static all: FakeWorker[] = [];
    onmessage: ((e: { data: unknown }) => void) | null = null;
    onerror: (() => void) | null = null;
    got: Message[] = [];
    constructor() {
        FakeWorker.all.push(this);
    }
    answer(data: unknown) {
        queueMicrotask(() => this.onmessage?.({ data }));
    }
    postMessage(m: Message) {
        this.got.push(m);

        if (m.type === 'precise') {
            this.answer({ progress: { loaded: 50, total: 100 } });
            this.answer({ id: m.id, result: { ready: true } });
        } else if (m.type !== 'process' || !m.precise) {
            this.answer({ id: m.id, result: { small: true } });
        }
    }
    terminate() {}
}

const store = new Map<string, string>();
const pc = (deviceMemory: number | undefined, userAgent = 'Windows Chrome') =>
    vi.stubGlobal('navigator', { deviceMemory, userAgent });
const types = (w: FakeWorker) => w.got.map((m) => m.type);

beforeEach(() => {
    FakeWorker.all = [];
    store.clear();
    vi.useFakeTimers();
    vi.spyOn(console, 'warn').mockImplementation(() => undefined);
    vi.stubGlobal('Worker', FakeWorker);
    vi.stubGlobal('OffscreenCanvas', class {});
    vi.stubGlobal('createImageBitmap', () => undefined);
    vi.stubGlobal('location', { href: 'https://shop.test/dashboard' });
    vi.stubGlobal('localStorage', {
        getItem: (k: string) => store.get(k) ?? null,
        setItem: (k: string, v: string) => store.set(k, v),
    });
});
afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
});

describe('which computers get the precise model', () => {
    it('needs 8 GB of memory and no phone', () => {
        for (const [memory, agent, ok] of [
            [4, undefined, false],
            [undefined, undefined, false],
            [8, undefined, true],
            [16, undefined, true],
            [8, 'Android Mobile', false],
        ] as const) {
            pc(memory, agent);
            expect(canRunPrecise()).toBe(ok);
        }
    });

    it('does not even download it on a 4 GB PC', async () => {
        pc(4);
        const result = await new PhotoEngine().process(
            new Blob(),
            {} as PresetRules,
        );

        expect(result).not.toBeNull();
        expect(types(FakeWorker.all[0])).toEqual(['init', 'process']);
    });
});

describe('a computer that turns out too weak', () => {
    it('does the same photo with the small model and remembers it', async () => {
        pc(8);
        const engine = new PhotoEngine();
        const photo = engine.process(new Blob(), {} as PresetRules);
        await vi.advanceTimersByTimeAsync(PRECISE_TIMEOUT_MS + 10);

        expect(await photo).toMatchObject({ small: true });
        expect(types(FakeWorker.all[0])).toEqual([
            'init',
            'precise',
            'process',
        ]);
        expect(types(FakeWorker.all[1])).toEqual(['init', 'process']);

        // Later photos, and a reload of the page, go straight to the small model.
        expect(
            await engine.process(new Blob(), {} as PresetRules),
        ).toMatchObject({ small: true });
        expect(FakeWorker.all).toHaveLength(2);
        expect(canRunPrecise()).toBe(false);
    });

    it('also when the worker crashes, for every photo that was in it', async () => {
        pc(8);
        const engine = new PhotoEngine();
        const photos = [1, 2].map(() =>
            engine.process(new Blob(), {} as PresetRules),
        );
        await vi.advanceTimersByTimeAsync(10);
        FakeWorker.all[0].onerror?.();

        for (const r of await Promise.all(photos)) {
            expect(r).toMatchObject({ small: true });
        }
    });
});

it('reports the download and then that it is over', async () => {
    pc(8);
    const seen: (Progress | null)[] = [];
    const engine = new PhotoEngine();
    engine.onDownload((p) => seen.push(p));
    await engine.warmUp();
    await vi.advanceTimersByTimeAsync(10);

    expect(seen).toEqual([null, { loaded: 50, total: 100 }, null]);
});
