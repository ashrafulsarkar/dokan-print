<script setup lang="ts">
import { IdCard } from '@lucide/vue';
import { useDocumentVisibility, useIntervalFn } from '@vueuse/core';
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import CustomerShell from '@/components/customer/CustomerShell.vue';
import ScanEditor from '@/components/scan/ScanEditor.vue';
import { postJson, useUploadQueue } from '@/composables/useUploadQueue';
import type { QueueKind } from '@/composables/useUploadQueue';
import { localDigits } from '@/i18n';
import { UploadError } from '@/lib/chunkedUpload';
import {
    openOrders,
    refreshOpenOrders,
    rememberOrder,
} from '@/lib/recentOrders';
import type { RecentOrder } from '@/lib/recentOrders';
import customer from '@/routes/customer';
import type { CustomerShop, PresetRules, UploadLimits } from '@/types/dokan';

const props = defineProps<{
    shop: CustomerShop;
    presets: PresetRules[];
    defaultPresetId: number | null;
    limits: UploadLimits;
    turnstileSiteKey: string | null;
    counters: { id: number; name: string }[];
    counterId: number | null;
}>();

const { t } = useI18n();

const queue = useUploadQueue({
    uploadUrl: customer.uploads.store(props.shop.slug).url,
    chunkBytes: props.limits.chunk_bytes,
    maxBytes: props.limits.max_bytes,
    messages: {
        tooLarge: t('upload.too_large', {
            mb: Math.round(props.limits.max_bytes / 1048576),
        }),
        pdfPassword: t('upload.pdf_password'),
        unsupported: t('upload.unsupported'),
        failed: t('upload.failed'),
    },
});

/** null = the customer did not choose; the shop's default applies (§5.1). */
const chosenPresetId = ref<number | null>(null);
const copies = ref<number | null>(null);
const color = ref<boolean | null>(null);
const note = ref('');
const name = ref('');
const phone = ref('');
const wantSms = ref(false);
const counterId = ref<number | null>(props.counterId);
// The card page keeps the counter picked here (or from the counter's QR link).
const cardHref = computed(() =>
    props.shop.card_url && counterId.value
        ? `${props.shop.card_url}?counter=${counterId.value}`
        : (props.shop.card_url ?? ''),
);
const keepPhotos = ref(false);
const showMore = ref(props.shop.phone_required);
const submitting = ref(false);
const errors = ref<Record<string, string>>({});
const done = ref<{
    public_id: string;
    token_no: number;
    status_url: string;
    estimate: string | null;
} | null>(null);
const recent = ref<RecentOrder[]>([]);
const turnstileToken = ref<string | null>(null);
const turnstileBox = ref<HTMLElement | null>(null);

const photoInput = ref<HTMLInputElement | null>(null);
const docInput = ref<HTMLInputElement | null>(null);
const paperInput = ref<HTMLInputElement | null>(null);

const hasPhotos = computed(() =>
    queue.items.value.some((i) => i.kind === 'photo'),
);
// The tiles light up for the kinds the customer has actually added.
const tileClass = (kind: QueueKind) =>
    queue.items.value.some((i) => i.kind === kind) ? 'border-teal-700' : '';
const hasDocuments = computed(() =>
    queue.items.value.some((i) => i.kind !== 'photo'),
);
const busy = computed(() =>
    queue.items.value.some(
        (i) => i.status === 'preparing' || i.status === 'uploading',
    ),
);
const ready = computed(() =>
    queue.items.value.filter((i) => i.status === 'done' && i.uploadId),
);
const canSubmit = computed(
    () =>
        ready.value.length > 0 &&
        !busy.value &&
        !submitting.value &&
        props.shop.accepting,
);

function pick(kind: QueueKind) {
    if (kind === 'photo') {
        photoInput.value?.click();
    } else if (kind === 'paper') {
        paperInput.value?.click();
    } else {
        docInput.value?.click();
    }
}

/** Paper photos waiting in the scanner editor. */
const scanFiles = ref<File[] | null>(null);

function scanned(files: File[]) {
    scanFiles.value = null;
    void queue.addPaperPages(files);
}

function onFiles(kind: QueueKind, e: Event) {
    const input = e.target as HTMLInputElement;
    const files = Array.from(input.files ?? []);
    input.value = '';

    if (!files.length) {
        return;
    }

    if (kind === 'photo') {
        queue.addPhotos(files);
    } else if (kind === 'paper') {
        // Corners, look and page order first; the PDF is made when the customer is happy.
        scanFiles.value = files.filter((f) => f.type.startsWith('image/'));
    } else {
        void queue.addDocuments(files);
    }
}

function choosePreset(id: number) {
    chosenPresetId.value = chosenPresetId.value === id ? null : id;
}

function stepCopies(delta: number) {
    const base =
        copies.value ??
        (hasPhotos.value
            ? props.shop.default_photo_copies
            : props.shop.default_doc_copies);
    copies.value = Math.min(100, Math.max(1, base + delta));
}

async function submit() {
    if (!canSubmit.value) {
        return;
    }

    errors.value = {};

    if (
        (props.shop.phone_required || keepPhotos.value || wantSms.value) &&
        !phone.value.trim()
    ) {
        errors.value.phone = t('upload.phone_required');
        showMore.value = true;

        return;
    }

    submitting.value = true;

    try {
        const res = await postJson<{
            public_id: string;
            token_no: number;
            status_url: string;
            estimate: string | null;
        }>(customer.orders.store(props.shop.slug).url, {
            items: ready.value.map((i) => ({
                upload_id: i.uploadId,
                preset_id: i.kind === 'photo' ? chosenPresetId.value : null,
                copies: copies.value,
                color: i.kind === 'photo' ? null : color.value,
            })),
            note: note.value || null,
            name: name.value || null,
            phone: phone.value || null,
            keep_photos: keepPhotos.value,
            sms: wantSms.value,
            counter_id: counterId.value,
            turnstile_token: turnstileToken.value,
        });

        done.value = res;
        rememberOrder({
            public_id: res.public_id,
            token_no: res.token_no,
            shop: props.shop.name,
            status_url: res.status_url,
            at: new Date().toISOString(),
        });
        queue.clear();
        window.scrollTo({ top: 0 });
    } catch (e) {
        if (e instanceof UploadError && Object.keys(e.errors).length) {
            errors.value = Object.fromEntries(
                Object.entries(e.errors).map(([k, v]) => [
                    k.startsWith('items') ? 'items' : k,
                    v[0],
                ]),
            );
            if (errors.value.phone || errors.value.name) {
                showMore.value = true;
            }
        } else {
            errors.value.items =
                e instanceof UploadError && e.status === 0
                    ? t('common.offline')
                    : t('common.error');
        }
        resetTurnstile();
    } finally {
        submitting.value = false;
    }
}

/** Tokens the customer still waits for; finished ones drop off the list. */
async function showRecent() {
    recent.value = openOrders();
    recent.value = await refreshOpenOrders();
}

// Back from the shop's counter or the status page: check again.
const visibility = useDocumentVisibility();
watch(visibility, (v) => v === 'visible' && void showRecent());
// The list may stay open while the shop hands the order over.
useIntervalFn(() => {
    if (recent.value.length && visibility.value === 'visible') {
        void showRecent();
    }
}, 30_000);

function again() {
    done.value = null;
    note.value = '';
    copies.value = null;
    color.value = null;
    void showRecent();
}

declare global {
    interface Window {
        turnstile?: {
            render: (el: HTMLElement, o: Record<string, unknown>) => string;
            reset: (id?: string) => void;
        };
    }
}

let turnstileId: string | undefined;

function loadTurnstile() {
    if (!props.turnstileSiteKey) {
        return;
    }

    const script = document.createElement('script');
    script.src =
        'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
    script.async = true;
    script.onload = () => {
        if (window.turnstile && turnstileBox.value) {
            turnstileId = window.turnstile.render(turnstileBox.value, {
                sitekey: props.turnstileSiteKey,
                appearance: 'interaction-only',
                callback: (token: string) => (turnstileToken.value = token),
            });
        }
    };
    document.head.appendChild(script);
}

function resetTurnstile() {
    turnstileToken.value = null;
    window.turnstile?.reset(turnstileId);
}

onMounted(() => {
    void showRecent();
    loadTurnstile();

    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register('/sw.js').catch(() => undefined);
    }
});
</script>

<template>
    <CustomerShell
        :title="shop.name"
        :shop-name="shop.name"
        :shop-slug="shop.slug"
        :logo-url="shop.logo_url"
        :brand="shop.brand"
    >
        <!-- Order sent: big token number (§5.3) -->
        <section v-if="done" class="space-y-6 text-center" data-test="done">
            <div class="rounded-2xl bg-white p-6 shadow-sm dark:bg-slate-900">
                <p class="text-lg font-medium text-teal-700">
                    {{ t('upload.done_title') }}
                </p>
                <p class="mt-4 text-sm text-slate-500">
                    {{ t('upload.your_token') }}
                </p>
                <p class="text-7xl font-bold tracking-tight" data-test="token">
                    {{ localDigits(done.token_no) }}
                </p>
                <p class="mt-2 text-sm text-slate-500">
                    {{ t('upload.show_token') }}
                </p>
                <p v-if="done.estimate" class="mt-4 text-lg">
                    {{ t('upload.estimate', { amount: done.estimate }) }}
                </p>
            </div>
            <a
                :href="done.status_url"
                class="block rounded-xl bg-teal-700 py-4 text-lg font-semibold text-white"
                >{{ t('upload.track') }}</a
            >
            <button
                type="button"
                class="w-full rounded-xl border py-3"
                @click="again"
            >
                {{ t('upload.new_order') }}
            </button>
        </section>

        <section v-else class="space-y-5">
            <p
                v-if="!shop.accepting"
                class="rounded-lg bg-red-50 p-3 text-red-800"
            >
                {{ t('upload.unavailable') }}
            </p>
            <p
                v-else-if="!shop.is_open"
                class="rounded-lg bg-amber-50 p-3 text-amber-900"
            >
                {{ t('upload.closed') }}
            </p>
            <p
                v-if="shop.welcome_message"
                class="text-slate-600 dark:text-slate-300"
            >
                {{ shop.welcome_message }}
            </p>
            <a
                v-if="shop.card_url && shop.accepting"
                :href="cardHref"
                class="flex items-center gap-3 rounded-xl border bg-white p-3 text-left dark:bg-slate-900"
                data-test="card-link"
            >
                <IdCard
                    class="size-8 shrink-0 text-teal-700 dark:text-teal-300"
                    aria-hidden="true"
                />
                <span>
                    <span class="block font-semibold">{{
                        t('card.link')
                    }}</span>
                    <span class="block text-sm text-slate-500">{{
                        t('card.link_hint')
                    }}</span>
                </span>
            </a>
            <a
                v-if="shop.cv_url && shop.accepting"
                :href="shop.cv_url"
                class="flex items-center gap-3 rounded-xl border bg-white p-3 text-left dark:bg-slate-900"
                data-test="cv-link"
            >
                <span class="text-2xl">📄</span>
                <span>
                    <span class="block font-semibold">{{ t('cv.link') }}</span>
                    <span class="block text-sm text-slate-500">{{
                        t('cv.link_hint')
                    }}</span>
                </span>
            </a>
            <a
                v-if="shop.telegram_url && shop.accepting"
                :href="shop.telegram_url"
                target="_blank"
                rel="noopener"
                class="inline-block text-sm text-sky-700 underline"
                >{{ t('upload.telegram') }}</a
            >

            <!-- Counter (Phase 5): preselected by the counter's QR link -->
            <div v-if="counters.length" data-test="counter-pick">
                <h2 class="mb-2 text-sm font-semibold">
                    {{ t('counters.pick') }}
                </h2>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="c in counters"
                        :key="c.id"
                        type="button"
                        class="rounded-full border px-4 py-2 text-sm"
                        :class="
                            counterId === c.id
                                ? 'border-teal-700 bg-teal-700 text-white'
                                : 'bg-white dark:bg-slate-900'
                        "
                        @click="counterId = counterId === c.id ? null : c.id"
                    >
                        {{ c.name }}
                    </button>
                </div>
            </div>

            <!-- Step 1: what to print -->
            <div>
                <h2 class="mb-3 text-lg font-semibold">
                    {{ t('upload.what') }}
                </h2>
                <div class="grid grid-cols-3 gap-2">
                    <button
                        v-if="shop.accept_photos"
                        type="button"
                        data-test="pick-photo"
                        class="flex flex-col items-center gap-1 rounded-xl border-2 bg-white p-3 text-center active:scale-95 dark:bg-slate-900"
                        :class="tileClass('photo')"
                        @click="pick('photo')"
                    >
                        <span class="text-3xl">🧑</span>
                        <span class="font-semibold">{{
                            t('upload.photo')
                        }}</span>
                        <span class="text-xs leading-tight text-slate-500">{{
                            t('upload.photo_hint')
                        }}</span>
                    </button>
                    <button
                        v-if="shop.accept_documents"
                        type="button"
                        data-test="pick-document"
                        class="flex flex-col items-center gap-1 rounded-xl border-2 bg-white p-3 text-center active:scale-95 dark:bg-slate-900"
                        :class="tileClass('document')"
                        @click="pick('document')"
                    >
                        <span class="text-3xl">📄</span>
                        <span class="font-semibold">{{
                            t('upload.document')
                        }}</span>
                        <span class="text-xs leading-tight text-slate-500">{{
                            t('upload.document_hint')
                        }}</span>
                    </button>
                    <button
                        v-if="shop.accept_documents"
                        type="button"
                        data-test="pick-paper"
                        class="flex flex-col items-center gap-1 rounded-xl border-2 bg-white p-3 text-center active:scale-95 dark:bg-slate-900"
                        :class="tileClass('paper')"
                        @click="pick('paper')"
                    >
                        <span class="text-3xl">📷</span>
                        <span class="font-semibold">{{
                            t('upload.paper')
                        }}</span>
                        <span class="text-xs leading-tight text-slate-500">{{
                            t('upload.paper_hint')
                        }}</span>
                    </button>
                </div>
                <input
                    ref="photoInput"
                    type="file"
                    accept="image/*,.heic,.heif"
                    multiple
                    class="hidden"
                    data-test="photo-input"
                    @change="onFiles('photo', $event)"
                />
                <input
                    ref="docInput"
                    type="file"
                    accept=".pdf,.doc,.docx,image/*"
                    multiple
                    class="hidden"
                    data-test="document-input"
                    @change="onFiles('document', $event)"
                />
                <input
                    ref="paperInput"
                    data-test="paper-input"
                    type="file"
                    accept="image/*"
                    multiple
                    class="hidden"
                    @change="onFiles('paper', $event)"
                />
            </div>

            <!-- Files -->
            <ul
                v-if="queue.items.value.length"
                class="space-y-2"
                data-test="items"
            >
                <li
                    v-for="item in queue.items.value"
                    :key="item.id"
                    class="flex items-center gap-3 rounded-xl bg-white p-2 shadow-sm dark:bg-slate-900"
                >
                    <div
                        class="size-16 shrink-0 overflow-hidden rounded-md bg-slate-100"
                    >
                        <img
                            v-if="item.preview"
                            :src="item.preview"
                            alt=""
                            class="size-full object-cover"
                        />
                        <div
                            v-else
                            class="flex size-full items-center justify-center text-2xl"
                        >
                            📄
                        </div>
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium">
                            {{ item.name }}
                        </p>
                        <p v-if="item.pages" class="text-xs text-slate-500">
                            {{
                                t('upload.pages', {
                                    n: localDigits(item.pages),
                                })
                            }}
                        </p>
                        <p
                            v-if="item.status === 'preparing'"
                            class="text-xs text-teal-700"
                        >
                            {{ t('upload.preparing') }}
                        </p>
                        <div
                            v-else-if="item.status === 'uploading'"
                            class="mt-1"
                        >
                            <div
                                class="h-1.5 overflow-hidden rounded bg-slate-200"
                            >
                                <div
                                    class="h-full bg-teal-600 transition-all"
                                    :style="{ width: item.progress + '%' }"
                                />
                            </div>
                            <p class="text-xs text-slate-500">
                                {{
                                    t('upload.uploading', {
                                        pct: localDigits(item.progress),
                                    })
                                }}
                            </p>
                        </div>
                        <p
                            v-else-if="item.status === 'done'"
                            class="text-xs text-teal-700"
                            data-test="item-done"
                        >
                            ✓ {{ t('upload.uploaded') }}
                        </p>
                        <p v-else class="text-xs text-red-700">
                            {{ item.error }}
                            <button
                                v-if="item.retry"
                                type="button"
                                class="ml-1 underline"
                                @click="item.retry()"
                            >
                                {{ t('common.retry') }}
                            </button>
                        </p>
                    </div>
                    <button
                        type="button"
                        class="p-2 text-slate-400"
                        :aria-label="t('upload.remove')"
                        @click="queue.remove(item)"
                    >
                        ✕
                    </button>
                </li>
            </ul>

            <!-- Optional choices (§5.1: everything except the files is optional) -->
            <div
                v-if="queue.items.value.length"
                class="space-y-4 rounded-xl bg-white p-4 shadow-sm dark:bg-slate-900"
            >
                <div v-if="hasPhotos && presets.length > 1">
                    <p class="text-sm font-medium">
                        {{ t('upload.size') }}
                        <span class="text-xs font-normal text-slate-500"
                            >· {{ t('upload.size_hint') }}</span
                        >
                    </p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <button
                            v-for="p in presets"
                            :key="p.id"
                            type="button"
                            class="rounded-full border px-3 py-1.5 text-sm"
                            :class="
                                chosenPresetId === p.id
                                    ? 'border-teal-700 bg-teal-700 text-white'
                                    : ''
                            "
                            @click="choosePreset(p.id)"
                        >
                            {{ p.name }}
                        </button>
                    </div>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <p class="text-sm font-medium">
                        {{ t('upload.copies') }}<br /><span
                            class="text-xs font-normal text-slate-500"
                            >{{ t('upload.copies_hint') }}</span
                        >
                    </p>
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            class="size-10 rounded-full border text-xl"
                            @click="stepCopies(-1)"
                        >
                            −
                        </button>
                        <span class="w-8 text-center text-lg">{{
                            copies === null ? '–' : localDigits(copies)
                        }}</span>
                        <button
                            type="button"
                            class="size-10 rounded-full border text-xl"
                            @click="stepCopies(1)"
                        >
                            +
                        </button>
                    </div>
                </div>
                <label
                    v-if="hasDocuments"
                    class="flex items-center justify-between text-sm font-medium"
                >
                    {{ t('upload.color') }}
                    <input
                        v-model="color"
                        type="checkbox"
                        class="size-5 accent-teal-700"
                    />
                </label>

                <button
                    v-if="!showMore"
                    type="button"
                    class="text-sm text-teal-700 underline"
                    @click="showMore = true"
                >
                    {{ t('upload.more') }}
                </button>
                <div v-else class="space-y-3">
                    <label class="block text-sm">
                        {{ t('upload.note') }}
                        <textarea
                            v-model="note"
                            rows="2"
                            maxlength="1000"
                            :placeholder="t('upload.note_placeholder')"
                            class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                        />
                    </label>
                    <label class="block text-sm">
                        {{ t('upload.name') }}
                        <input
                            v-model="name"
                            type="text"
                            maxlength="100"
                            autocomplete="name"
                            class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                        />
                    </label>
                    <label class="block text-sm">
                        {{ t('upload.phone')
                        }}<span
                            v-if="shop.phone_required || keepPhotos || wantSms"
                        >
                            *</span
                        >
                        <input
                            v-model="phone"
                            type="tel"
                            inputmode="tel"
                            maxlength="14"
                            autocomplete="tel"
                            placeholder="01XXXXXXXXX"
                            class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                        />
                        <span
                            v-if="errors.phone"
                            class="text-xs text-red-700"
                            >{{ errors.phone }}</span
                        >
                    </label>
                    <label
                        v-if="shop.sms_available"
                        class="flex items-center gap-2 text-sm"
                    >
                        <input
                            v-model="wantSms"
                            type="checkbox"
                            class="size-4 accent-teal-700"
                            data-test="want-sms"
                        />
                        {{ t('upload.sms') }}
                    </label>
                    <label
                        v-if="hasPhotos && shop.keep_photos_allowed !== false"
                        class="flex items-center gap-2 text-sm"
                    >
                        <input
                            v-model="keepPhotos"
                            type="checkbox"
                            class="size-4 accent-teal-700"
                        />
                        {{
                            t('upload.keep_photos', {
                                n: localDigits(shop.saved_photo_days),
                            })
                        }}
                    </label>
                </div>
            </div>

            <div ref="turnstileBox" />
            <p
                v-if="errors.items || errors.turnstile"
                class="text-sm text-red-700"
            >
                {{ errors.items ?? errors.turnstile }}
            </p>

            <p class="text-center text-xs text-slate-500">
                {{
                    t('upload.privacy', {
                        hours: localDigits(limits.retention_hours),
                    })
                }}
            </p>

            <!-- Recent orders on this phone -->
            <div
                v-if="recent.length && !queue.items.value.length"
                class="space-y-2"
                data-test="recent-orders"
            >
                <h3 class="text-sm font-medium text-slate-500">
                    {{ t('upload.recent') }}
                </h3>
                <a
                    v-for="o in recent"
                    :key="o.public_id"
                    :href="o.status_url"
                    class="flex justify-between rounded-lg bg-white p-3 text-sm shadow-sm dark:bg-slate-900"
                >
                    <span>{{ o.shop }}</span>
                    <span class="font-semibold"
                        >{{ t('common.token') }}
                        {{ localDigits(o.token_no) }}</span
                    >
                </a>
            </div>
        </section>

        <!-- Sticky send button, thumb-reachable on 360px phones -->
        <div
            v-if="!done && queue.items.value.length"
            class="fixed inset-x-0 bottom-0 border-t bg-white p-3 dark:bg-slate-900"
        >
            <button
                type="button"
                data-test="submit"
                :disabled="!canSubmit"
                class="mx-auto block w-full max-w-lg rounded-xl bg-teal-700 py-4 text-lg font-semibold text-white disabled:opacity-50"
                @click="submit"
            >
                {{
                    submitting
                        ? t('upload.submitting')
                        : busy
                          ? t('upload.wait_uploads')
                          : t('upload.submit')
                }}
            </button>
        </div>
        <ScanEditor
            v-if="scanFiles?.length"
            :files="scanFiles"
            @done="scanned"
            @cancel="scanFiles = null"
        />
    </CustomerShell>
</template>
