<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import BkashPayment from '@/components/customer/BkashPayment.vue';
import CustomerShell from '@/components/customer/CustomerShell.vue';
import { useSignal } from '@/composables/useSignal';
import { postJson, useUploadQueue } from '@/composables/useUploadQueue';
import { localDigits } from '@/i18n';
import { recentOrders, rememberOrder } from '@/lib/recentOrders';
import customer from '@/routes/customer';
import type { OrderStatusPayload, ShopBrand } from '@/types/dokan';

const props = defineProps<{
    order: OrderStatusPayload;
    shop: {
        name: string;
        slug: string;
        phone: string | null;
        brand: ShopBrand;
    };
    limits: { chunk_bytes: number };
    paid_flash: boolean | null;
}>();

const { t } = useI18n();
const order = ref<OrderStatusPayload>(props.order);
const sending = ref(false);
const sent = ref(false);
const fileInput = ref<HTMLInputElement | null>(null);

// Kept photos (§5.5): "আবার প্রিন্ট" only on the phone that placed the order
// (its link is in this phone's recent orders); "মুছে দিন" for whoever has the link.
const samePhone = recentOrders().some(
    (o) => o.public_id === props.order.public_id,
);
const reprintCopies = ref(props.order.kept_photos?.default_copies ?? 4);
const reprinting = ref(false);
const forgetting = ref(false);

async function reprint() {
    reprinting.value = true;

    try {
        const created = await postJson<{
            public_id: string;
            token_no: number;
            status_url: string;
        }>(customer.order.reprint(order.value.public_id).url, {
            copies: reprintCopies.value,
        });
        rememberOrder({
            public_id: created.public_id,
            token_no: created.token_no,
            shop: props.shop.name,
            status_url: created.status_url,
            at: new Date().toISOString(),
        });
        window.location.href = created.status_url;
    } catch {
        reprinting.value = false;
    }
}

async function forgetPhotos() {
    if (!confirm(t('status.forget_confirm'))) {
        return;
    }

    forgetting.value = true;

    try {
        order.value = await postJson<OrderStatusPayload>(
            customer.order.forgetPhotos(order.value.public_id).url,
            {},
        );
    } finally {
        forgetting.value = false;
    }
}

const steps = ['sent', 'printing', 'ready'] as const;
const stepIndex = computed(() =>
    steps.indexOf(order.value.stage as (typeof steps)[number]),
);

// Problem re-upload: originals only; the dashboard processes them (§5.4).
const queue = useUploadQueue({
    uploadUrl: customer.uploads.store(props.shop.slug).url,
    photoUrl: (id) =>
        customer.uploads.photo({ shop: props.shop.slug, upload: id }).url,
    chunkBytes: props.limits.chunk_bytes,
    maxBytes: 20 * 1048576,
    messages: {
        tooLarge: t('upload.too_large', { mb: 20 }),
        pdfPassword: t('upload.pdf_password'),
        unsupported: t('upload.unsupported'),
        failed: t('upload.failed'),
    },
});

async function refresh() {
    const previous = order.value.stage;

    try {
        const res = await fetch(
            customer.order.status(order.value.public_id).url,
            { headers: { Accept: 'application/json' } },
        );
        if (res.ok) {
            order.value = await res.json();
        }
    } catch {
        return;
    }

    if (
        order.value.stage !== previous &&
        (order.value.stage === 'ready' || order.value.stage === 'problem')
    ) {
        notify();
    }
}

useSignal(() => order.value.signal_url, order.value.signal_version, refresh);

/** Ready: a short beep and a vibration (§5.4). */
function notify() {
    try {
        navigator.vibrate?.([200, 100, 200]);
        const ctx = new AudioContext();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.frequency.value = 880;
        gain.gain.setValueAtTime(0.2, ctx.currentTime);
        gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.6);
        osc.connect(gain).connect(ctx.destination);
        osc.start();
        osc.stop(ctx.currentTime + 0.6);
    } catch {
        /* no audio permission yet */
    }
}

async function onFiles(e: Event) {
    const input = e.target as HTMLInputElement;
    const files = Array.from(input.files ?? []);
    input.value = '';
    if (!files.length) {
        return;
    }

    sending.value = true;
    await queue.addPhotos(files, null);

    while (
        queue.items.value.some(
            (i) => i.status === 'preparing' || i.status === 'uploading',
        )
    ) {
        await new Promise((r) => setTimeout(r, 300));
    }

    const ids = queue.items.value
        .filter((i) => i.uploadId)
        .map((i) => ({ upload_id: i.uploadId }));
    if (ids.length) {
        try {
            order.value = await postJson<OrderStatusPayload>(
                customer.order.items(order.value.public_id).url,
                { items: ids },
            );
            sent.value = true;
        } catch {
            /* stays on the problem screen; the customer can try again */
        }
    }
    queue.clear();
    sending.value = false;
}
</script>

<template>
    <CustomerShell
        :title="t('status.title', { token: order.token_no })"
        :shop-name="shop.name"
        :shop-slug="shop.slug"
        :brand="shop.brand"
    >
        <div class="space-y-6 text-center">
            <div class="rounded-2xl bg-white p-6 shadow-sm dark:bg-slate-900">
                <p class="text-sm text-slate-500">
                    {{ t('upload.your_token') }}
                </p>
                <p class="text-7xl font-bold" data-test="token">
                    {{ localDigits(order.token_no) }}
                </p>
                <p v-if="order.total" class="mt-3 text-lg">
                    {{ t('status.total', { amount: order.total }) }}
                </p>
                <p class="text-sm text-slate-500">
                    {{
                        t('status.items', { n: localDigits(order.item_count) })
                    }}
                </p>
            </div>

            <ol
                v-if="stepIndex >= 0"
                class="space-y-3 text-left"
                data-test="stages"
            >
                <li
                    v-for="(step, i) in steps"
                    :key="step"
                    class="flex items-center gap-3 rounded-xl p-3"
                    :class="
                        i <= stepIndex
                            ? 'bg-teal-50 dark:bg-teal-950'
                            : 'bg-white dark:bg-slate-900'
                    "
                >
                    <span
                        class="flex size-8 items-center justify-center rounded-full text-sm font-semibold"
                        :class="
                            i < stepIndex
                                ? 'bg-teal-700 text-white'
                                : i === stepIndex
                                  ? 'animate-pulse bg-teal-600 text-white'
                                  : 'bg-slate-200 text-slate-500'
                        "
                    >
                        {{
                            i < stepIndex ||
                            (i === stepIndex && step === 'ready')
                                ? '✓'
                                : localDigits(i + 1)
                        }}
                    </span>
                    <span
                        :class="
                            i === stepIndex ? 'font-semibold' : 'text-slate-500'
                        "
                        :data-test="
                            i === stepIndex ? 'current-stage' : undefined
                        "
                        >{{ t('status.' + step) }}</span
                    >
                </li>
            </ol>

            <div
                v-else-if="order.stage === 'problem'"
                class="space-y-3 rounded-xl bg-amber-50 p-4 text-left text-amber-950"
            >
                <p class="font-semibold">{{ t('status.problem') }}</p>
                <p v-if="order.problem_message">{{ order.problem_message }}</p>
                <button
                    type="button"
                    :disabled="sending"
                    class="w-full rounded-xl bg-teal-700 py-3 font-semibold text-white disabled:opacity-50"
                    @click="fileInput?.click()"
                >
                    {{
                        sending ? t('upload.submitting') : t('status.reupload')
                    }}
                </button>
                <input
                    ref="fileInput"
                    type="file"
                    accept="image/*,.heic,.heif"
                    multiple
                    class="hidden"
                    @change="onFiles"
                />
            </div>

            <div v-else class="rounded-xl bg-red-50 p-4 text-red-900">
                <p class="font-semibold">{{ t('status.cancelled') }}</p>
                <p v-if="order.cancel_reason">{{ order.cancel_reason }}</p>
            </div>

            <BkashPayment
                v-if="order.payment"
                :public-id="order.public_id"
                :payment="order.payment"
                :paid-flash="paid_flash"
                @update="(p) => (order.payment = p)"
            />

            <!-- Kept photos: reprint / delete (§5.5) -->
            <div
                v-if="order.kept_photos"
                class="space-y-3 rounded-xl bg-violet-50 p-4 text-left text-violet-950 dark:bg-violet-950 dark:text-violet-100"
                data-test="kept-photos"
            >
                <p class="font-semibold">📁 {{ t('status.kept_title') }}</p>
                <p v-if="order.kept_photos.count" class="text-sm">
                    {{
                        t('status.kept_text', {
                            date: order.kept_photos.expires_at
                                ? new Date(
                                      order.kept_photos.expires_at,
                                  ).toLocaleDateString('bn-BD')
                                : '',
                        })
                    }}
                </p>
                <p v-else class="text-sm">{{ t('status.kept_pending') }}</p>
                <div
                    v-if="order.kept_photos.count && samePhone"
                    class="flex items-center gap-2"
                >
                    <select
                        v-model.number="reprintCopies"
                        class="rounded-lg border px-2 py-2"
                        :aria-label="t('common.copies')"
                    >
                        <option
                            v-for="n in [1, 2, 4, 6, 8, 12]"
                            :key="n"
                            :value="n"
                        >
                            {{ localDigits(n) }} {{ t('common.copies') }}
                        </option>
                    </select>
                    <button
                        type="button"
                        :disabled="reprinting"
                        class="flex-1 rounded-xl bg-violet-700 py-2.5 font-semibold text-white disabled:opacity-50"
                        data-test="kept-reprint"
                        @click="reprint"
                    >
                        {{ t('status.reprint') }}
                    </button>
                </div>
                <button
                    type="button"
                    :disabled="forgetting"
                    class="text-sm underline"
                    data-test="kept-forget"
                    @click="forgetPhotos"
                >
                    {{ t('status.forget') }}
                </button>
            </div>

            <p v-if="sent" class="text-teal-700">
                {{ t('status.reuploaded') }}
            </p>
            <p class="text-xs text-slate-500">{{ t('status.live') }}</p>
            <a
                v-if="shop.phone"
                :href="'tel:' + shop.phone"
                class="inline-block rounded-lg border px-4 py-2 text-sm"
                >{{ t('status.call') }}</a
            >
        </div>
    </CustomerShell>
</template>
