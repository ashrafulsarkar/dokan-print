import { router } from '@inertiajs/vue3';
import { watch } from 'vue';
import type { Ref } from 'vue';
import { formPost } from '@/lib/formPost';
import { decodable } from '@/lib/pdfTools';
import { isMobile, isSupported, photoEngine } from '@/photo-engine';
import dashboard from '@/routes/dashboard';
import type { BoardOrder, PresetRules } from '@/types/dokan';

/**
 * Customers' photos arrive untouched as auto_pending; the shop's PC runs the Photo Engine
 * on them in the background while the order board is open (§6.2). A phone that has the
 * board open leaves them to the PC: it cannot run the precise model.
 */
export function useAutoProcess(
    orders: Ref<BoardOrder[]>,
    presets: Ref<PresetRules[]>,
) {
    const done = new Set<number>();
    let running = false;

    async function run() {
        if (running || isMobile() || !isSupported()) {
            return;
        }
        running = true;

        try {
            for (;;) {
                const item = orders.value
                    .flatMap((o) => o.items)
                    .find(
                        (i) =>
                            i.processing_status === 'auto_pending' &&
                            !done.has(i.id) &&
                            (i.urls.straightened || i.urls.original),
                    );

                if (!item) {
                    break;
                }

                done.add(item.id);
                const preset = presets.value.find(
                    (p) => p.id === item.preset_id,
                );
                const url = item.urls.straightened ?? item.urls.original;
                const endpoint = dashboard.items.autoResult(item.id).url;

                try {
                    if (!preset || !url) {
                        throw new Error('no preset');
                    }

                    const blob = await decodable(
                        await (
                            await fetch(url, { credentials: 'same-origin' })
                        ).blob(),
                    );
                    const engine = photoEngine();
                    const result = await engine.process(blob, preset, {
                        processedOn: 'dashboard',
                    });

                    if (!result) {
                        throw new Error('engine');
                    }

                    engine.forget(result.key);
                    await formPost(endpoint, {
                        straightened: result.straightened,
                        final: result.final,
                        mask: result.mask,
                        photo_params: JSON.stringify(result.params),
                        warnings: JSON.stringify(result.warnings),
                    });
                } catch (e) {
                    console.warn(
                        '[auto-process] item',
                        item.id,
                        'failed:',
                        (e as Error).message,
                    );
                    await formPost(endpoint, { failed: true }).catch(
                        () => undefined,
                    );
                }

                router.reload({ only: ['orders'] });
            }
        } finally {
            running = false;
        }
    }

    // Have the models ready before the first order comes in.
    if (!isMobile()) {
        void photoEngine().warmUp();
    }

    watch(orders, () => void run(), { immediate: true, deep: false });
}
