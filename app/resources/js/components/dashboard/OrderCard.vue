<script setup lang="ts">
import { IdCard } from '@lucide/vue';
import { router } from '@inertiajs/vue3';
import { computed, inject, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useFeature } from '@/composables/useFeature';
import { localDigits } from '@/i18n';
import { statusChangeKey } from '@/lib/localAgent';
import type { StatusAction } from '@/lib/localAgent';
import dashboard from '@/routes/dashboard';
import type {
    BoardItem,
    BoardOrder,
    PresetRules,
    ShopServiceOption,
} from '@/types/dokan';

const props = defineProps<{
    order: BoardOrder;
    presets: PresetRules[];
    photoPapers: string[];
    selected: boolean;
    services?: ShopServiceOption[];
    counters?: { id: number; name: string }[];
}>();
const emit = defineEmits<{
    editPhoto: [item: BoardItem];
    editDocument: [item: BoardItem];
    problem: [order: BoardOrder];
    cancel: [order: BoardOrder];
    select: [];
    credit: [order: BoardOrder];
    keepPhotos: [order: BoardOrder];
    addService: [order: BoardOrder, service: ShopServiceOption];
    editService: [item: BoardItem];
    cardCopy: [order: BoardOrder, items: BoardItem[]];
    tools: [order: BoardOrder, items: BoardItem[]];
}>();
const { t } = useI18n();

const opts = { preserveScroll: true, preserveState: true };
const editingTotal = ref(false);
const totalInput = ref<string>('');

const minutes = computed(() =>
    Math.max(
        0,
        Math.round(
            (Date.now() - new Date(props.order.created_at).getTime()) / 60000,
        ),
    ),
);
const printable = computed(() => props.order.items.some((i) => i.can_print));

// Items included in a NID copy / merged PDF / shared sheet are shown under it.
const mainItems = computed(() =>
    props.order.items.filter(
        (i) => !i.combined_into_id && i.type !== 'manual_service',
    ),
);
const workList = computed(() =>
    props.order.items.filter((i) => i.type === 'manual_service'),
);
const membersOf = (id: number) =>
    props.order.items.filter((i) => i.combined_into_id === id);

// Selection for the file tools / NID copy / shared sheet (§6.4, §7.1, §7.2).
const picked = ref<number[]>([]);
const pickedItems = computed(() =>
    mainItems.value.filter((i) => picked.value.includes(i.id)),
);
const isImageDoc = (i: BoardItem) =>
    i.type === 'document' && (i.mime ?? '').startsWith('image/');
const isPdfDoc = (i: BoardItem) =>
    i.type === 'document' && !!i.urls.print && i.processing_status === 'ready';
const can = useFeature();
const canCardCopy = computed(
    () =>
        can('nid_tool') &&
        pickedItems.value.length >= 1 &&
        pickedItems.value.length <= 2 &&
        pickedItems.value.every(isImageDoc),
);
const canTools = computed(
    () =>
        can('nid_tool') &&
        pickedItems.value.length >= 1 &&
        pickedItems.value.every((i) => isPdfDoc(i) || isImageDoc(i)),
);
const canCombine = computed(() => {
    const items = pickedItems.value;
    const first = items[0];

    return (
        items.length >= 2 &&
        items.every(
            (i) =>
                i.type === 'photo_sheet' &&
                !i.is_shared_sheet &&
                i.processing_status === 'ready' &&
                i.preset_id === first.preset_id,
        )
    );
});
// Several photos of paper sent as documents → suggest one PDF (§7.2).
const paperPhotos = computed(() => mainItems.value.filter(isImageDoc));

function togglePick(item: BoardItem) {
    picked.value = picked.value.includes(item.id)
        ? picked.value.filter((id) => id !== item.id)
        : [...picked.value, item.id];
}

function combine() {
    post(dashboard.orders.combinePhotos(props.order.id).url, {
        items: picked.value,
    });
    picked.value = [];
}

function undoDerived(item: BoardItem) {
    router.delete(dashboard.items.derived.destroy(item.id).url, opts);
}

function pickService(event: Event) {
    const select = event.target as HTMLSelectElement;
    const service = props.services?.find((s) => s.id === Number(select.value));
    select.value = '';

    if (service) {
        emit('addService', props.order, service);
    }
}

function setDone(item: BoardItem, done: boolean) {
    post(dashboard.items.done(item.id).url, { done });
}

function removeService(item: BoardItem) {
    router.delete(dashboard.items.service.destroy(item.id).url, opts);
}

function openCardCopy() {
    emit('cardCopy', props.order, pickedItems.value);
    picked.value = [];
}

function openTools(items: BoardItem[]) {
    emit('tools', props.order, items);
    picked.value = [];
}

function canEdit(item: BoardItem): boolean {
    if (item.type === 'photo_sheet') {
        return !item.is_shared_sheet && !item.from_saved;
    }

    return item.type === 'document' || item.type === 'nid_copy';
}

function rejectPayment() {
    if (
        props.order.pending_payment &&
        confirm(t('board.bkash_reject_confirm'))
    ) {
        post(
            dashboard.orderPayments.reject(props.order.pending_payment.id).url,
        );
    }
}

// From the order board: online straight to the server, offline into the agent's queue
// (decision 100). Without a board around (tests, other pages) straight to the server.
const statusChange = inject(statusChangeKey, null);
function changeStatus(action: Extract<StatusAction, 'ready' | 'delivered'>) {
    if (statusChange) {
        statusChange(props.order.id, action);
    } else {
        post(dashboard.orders[action](props.order.id).url);
    }
}

function post(
    url: string,
    data: Record<string, unknown> = {},
    method: 'post' | 'put' = 'post',
) {
    router[method](url, data as never, opts);
}

function printItem(item: BoardItem) {
    post(dashboard.items.print(item.id).url);
}

function printAll() {
    post(dashboard.orders.printAll(props.order.id).url);
}

function photoOptions(
    item: BoardItem,
    patch: Partial<{ preset_id: number; copies: number; paper: string }>,
) {
    router.put(
        dashboard.items.photoOptions(item.id).url,
        {
            preset_id: item.preset_id ?? props.presets[0]?.id,
            copies: item.copies,
            paper: item.paper,
            ...patch,
        },
        opts,
    );
}

function saveTotal(reset = false) {
    router.put(
        dashboard.orders.price(props.order.id).url,
        {
            total:
                reset || totalInput.value === ''
                    ? null
                    : Number(totalInput.value),
        },
        opts,
    );
    editingTotal.value = false;
}

function statusLabel(item: BoardItem): { text: string; tone: string } | null {
    if (item.print) {
        const tone =
            item.print.status === 'failed'
                ? 'bg-red-100 text-red-800'
                : item.print.status === 'printed'
                  ? 'bg-teal-100 text-teal-800'
                  : 'bg-sky-100 text-sky-800';

        return {
            text:
                t('board.job.' + item.print.status) +
                (item.print.error ? ` — ${item.print.error}` : ''),
            tone,
        };
    }

    switch (item.processing_status) {
        case 'ready':
            return null;
        case 'auto_pending':
            return {
                text: t('board.auto_pending'),
                tone: 'bg-sky-100 text-sky-800',
            };
        case 'auto_failed':
            return {
                text: t('board.auto_failed'),
                tone: 'bg-amber-100 text-amber-900',
            };
        case 'error':
            return {
                text: item.processing_error ?? t('board.error'),
                tone: 'bg-red-100 text-red-800',
            };
        default:
            return {
                text: item.is_word ? t('board.word') : t('board.processing'),
                tone: 'bg-slate-100 text-slate-700',
            };
    }
}

defineExpose({ printAll, firstItem: () => props.order.items[0] });
</script>

<template>
    <article
        class="rounded-xl border bg-white p-3 shadow-sm transition dark:bg-slate-900"
        :class="selected ? 'ring-2 ring-teal-600' : ''"
        :data-test="'order-' + order.token_no"
        @click="emit('select')"
    >
        <header class="flex items-start gap-2">
            <span class="text-3xl leading-none font-bold">{{
                localDigits(order.token_no)
            }}</span>
            <div class="min-w-0 flex-1 text-xs text-slate-500">
                <p class="truncate text-sm text-slate-800 dark:text-slate-200">
                    {{ order.customer_name ?? '' }}
                    <span v-if="order.customer_phone"
                        >· {{ order.customer_phone }}</span
                    >
                </p>
                <p>
                    {{
                        minutes < 1
                            ? t('board.just_now')
                            : t('board.ago', { n: localDigits(minutes) })
                    }}
                    · {{ t('board.source.' + order.source) }}
                </p>
            </div>
            <span
                v-if="order.offline_pending"
                class="rounded-full bg-sky-100 px-2 py-0.5 text-xs text-sky-800"
                data-test="offline-pending-badge"
                >⏳ {{ t('board.offline_badge') }}</span
            >
            <span
                v-if="order.keep_photos"
                class="rounded bg-violet-100 px-1.5 py-0.5 text-xs text-violet-800"
                :title="t('board.keep_photos_hint')"
                >📁</span
            >
            <span
                v-if="order.payment_status === 'paid'"
                class="rounded bg-teal-100 px-1.5 py-0.5 text-xs text-teal-800"
                >{{
                    order.payment_method === 'bkash'
                        ? t('board.paid_bkash')
                        : t('board.paid')
                }}</span
            >
            <span
                v-else-if="order.part_paid"
                class="rounded bg-amber-100 px-1.5 py-0.5 text-xs text-amber-900"
                data-test="part-paid"
                >{{
                    t('board.part_paid', {
                        received: order.part_paid.received_display,
                        due: order.part_paid.due_display,
                    })
                }}</span
            >
        </header>

        <label
            v-if="counters?.length"
            class="mt-1 flex items-center gap-1 text-xs text-slate-600"
            @click.stop
        >
            {{ t('counters.move') }}:
            <select
                :value="order.counter?.id ?? ''"
                class="rounded border px-1 py-0.5 text-xs"
                data-test="order-counter"
                @change="
                    post(
                        dashboard.orders.counter(order.id).url,
                        {
                            counter_id:
                                ($event.target as HTMLSelectElement).value ||
                                null,
                        },
                        'put',
                    )
                "
            >
                <option value="">{{ t('counters.any') }}</option>
                <option v-for="c in counters" :key="c.id" :value="c.id">
                    {{ c.name }}
                </option>
            </select>
        </label>

        <div
            v-if="order.pending_payment"
            class="mt-2 flex flex-wrap items-center gap-2 rounded bg-pink-50 p-2 text-sm text-pink-950"
            data-test="bkash-claim"
        >
            <span class="grow">
                {{
                    t('board.bkash_pending', {
                        amount: order.pending_payment.amount_display,
                        trx: order.pending_payment.trx_id,
                        sender: order.pending_payment.sender_number,
                    })
                }}
            </span>
            <button
                type="button"
                class="rounded bg-pink-600 px-2 py-1 text-white"
                data-test="bkash-confirm"
                @click.stop="
                    post(
                        dashboard.orderPayments.confirm(
                            order.pending_payment.id,
                        ).url,
                    )
                "
            >
                {{ t('board.bkash_confirm') }}
            </button>
            <button
                type="button"
                class="rounded border border-pink-300 px-2 py-1"
                @click.stop="rejectPayment"
            >
                {{ t('board.bkash_reject') }}
            </button>
        </div>

        <p
            v-if="order.customer_note"
            class="mt-2 rounded bg-amber-50 p-2 text-sm text-amber-950"
        >
            📝 {{ order.customer_note }}
        </p>
        <p
            v-if="order.status === 'needs_customer'"
            class="mt-2 rounded bg-orange-50 p-2 text-sm text-orange-900"
        >
            ⏳ {{ order.problem_message }}
        </p>

        <!-- Tools for the ticked items -->
        <div
            v-if="pickedItems.length"
            class="mt-2 flex flex-wrap items-center gap-1 rounded-lg bg-slate-50 p-2 text-xs dark:bg-slate-800"
            data-test="tools-bar"
            @click.stop
        >
            <span class="mr-1 text-slate-500">{{
                t('tools.picked', { n: localDigits(pickedItems.length) })
            }}</span>
            <button
                v-if="canCardCopy"
                type="button"
                class="rounded bg-indigo-700 px-2 py-1 text-white"
                data-test="card-copy"
                @click="openCardCopy"
            >
                <IdCard
                    class="mr-1 inline size-[1.2em] align-[-0.2em] text-teal-700 dark:text-teal-300"
                    aria-hidden="true"
                />{{ t('tools.card_copy') }}
            </button>
            <button
                v-if="canTools"
                type="button"
                class="rounded border bg-white px-2 py-1 dark:bg-slate-900"
                data-test="file-tools"
                @click="openTools(pickedItems)"
            >
                🧰 {{ t('tools.title') }}
            </button>
            <button
                v-if="canCombine"
                type="button"
                class="rounded border bg-white px-2 py-1 dark:bg-slate-900"
                data-test="combine"
                @click="combine"
            >
                🖼 {{ t('tools.combine') }}
            </button>
            <button
                type="button"
                class="ml-auto px-1 text-slate-400"
                @click="picked = []"
            >
                ✕
            </button>
        </div>
        <button
            v-else-if="paperPhotos.length >= 2 && can('nid_tool')"
            type="button"
            class="mt-2 w-full rounded-lg border border-dashed p-2 text-left text-xs text-slate-600"
            data-test="suggest-pdf"
            @click.stop="openTools(paperPhotos)"
        >
            💡
            {{ t('tools.suggest_pdf', { n: localDigits(paperPhotos.length) }) }}
        </button>

        <ul class="mt-2 space-y-2">
            <li
                v-for="item in mainItems"
                :key="item.id"
                class="flex gap-2 rounded-lg border p-2"
                :class="
                    picked.includes(item.id)
                        ? 'border-indigo-400 bg-indigo-50/50'
                        : ''
                "
                :data-test="'item-' + item.id"
            >
                <input
                    v-if="mainItems.length > 1 || isImageDoc(item)"
                    type="checkbox"
                    class="mt-1 size-4 shrink-0"
                    :checked="picked.includes(item.id)"
                    :aria-label="t('tools.pick')"
                    :data-test="'pick-' + item.id"
                    @click.stop="togglePick(item)"
                />
                <a
                    :href="
                        item.urls.print ??
                        item.urls.final ??
                        item.urls.original ??
                        '#'
                    "
                    target="_blank"
                    class="size-16 shrink-0 overflow-hidden rounded bg-slate-100"
                    @click.stop
                >
                    <img
                        v-if="item.urls.final || item.urls.thumb"
                        :src="(item.urls.final ?? item.urls.thumb)!"
                        alt=""
                        class="size-full object-contain"
                        loading="lazy"
                    />
                    <span
                        v-else
                        class="flex size-full items-center justify-center text-2xl"
                        >📄</span
                    >
                </a>
                <div class="min-w-0 flex-1 space-y-1 text-xs">
                    <p
                        class="truncate text-sm font-medium"
                        :title="item.original_name ?? ''"
                    >
                        {{ item.original_name }}
                    </p>

                    <!-- Photo: size / copies / paper; "ডিফল্ট" when the customer did not choose -->
                    <div
                        v-if="item.is_shared_sheet"
                        class="flex flex-wrap items-center gap-1"
                    >
                        <span
                            v-for="m in membersOf(item.id)"
                            :key="m.id"
                            class="inline-flex items-center gap-1 rounded bg-slate-100 px-1 py-0.5 dark:bg-slate-800"
                        >
                            <img
                                v-if="m.urls.thumb || m.urls.final"
                                :src="(m.urls.thumb ?? m.urls.final)!"
                                alt=""
                                class="h-6 w-5 object-cover"
                            />
                            × {{ localDigits(m.copies) }}
                        </span>
                        <span class="text-slate-500"
                            >· {{ item.paper }} ·
                            {{
                                t('tools.sheets', {
                                    n: localDigits(
                                        Number(item.paper_layout?.sheets ?? 1),
                                    ),
                                })
                            }}</span
                        >
                    </div>
                    <div
                        v-else-if="item.type === 'photo_sheet'"
                        class="flex flex-wrap items-center gap-1"
                    >
                        <select
                            :value="item.preset_id"
                            :disabled="item.from_saved"
                            :title="
                                item.from_saved
                                    ? t('board.saved_fixed_size')
                                    : ''
                            "
                            class="rounded border px-1 py-0.5"
                            @click.stop
                            @change="
                                photoOptions(item, {
                                    preset_id: Number(
                                        ($event.target as HTMLSelectElement)
                                            .value,
                                    ),
                                })
                            "
                        >
                            <option
                                v-for="p in presets"
                                :key="p.id"
                                :value="p.id"
                            >
                                {{ p.name }}
                            </option>
                        </select>
                        <span
                            v-if="item.defaults.includes('size')"
                            class="text-slate-400"
                            >({{ t('board.default_label') }})</span
                        >
                        <input
                            :value="item.copies"
                            type="number"
                            min="1"
                            max="100"
                            class="w-14 rounded border px-1 py-0.5"
                            @click.stop
                            @change="
                                photoOptions(item, {
                                    copies: Number(
                                        ($event.target as HTMLInputElement)
                                            .value,
                                    ),
                                })
                            "
                        />
                        <span
                            >{{ t('common.copies')
                            }}<span
                                v-if="item.defaults.includes('copies')"
                                class="text-slate-400"
                            >
                                ({{ t('board.default_label') }})</span
                            ></span
                        >
                        <select
                            :value="item.paper"
                            class="rounded border px-1 py-0.5"
                            @click.stop
                            @change="
                                photoOptions(item, {
                                    paper: ($event.target as HTMLSelectElement)
                                        .value,
                                })
                            "
                        >
                            <option
                                v-for="p in photoPapers"
                                :key="p"
                                :value="p"
                            >
                                {{ p }}
                            </option>
                        </select>
                    </div>
                    <p v-else class="text-slate-600 dark:text-slate-300">
                        <span v-if="item.page_count"
                            >{{ localDigits(item.page_count) }}
                            {{ t('common.pages')
                            }}<span v-if="item.page_range">
                                ({{ item.page_range }})</span
                            >
                            ·
                        </span>
                        {{ localDigits(item.copies) }} {{ t('common.copies')
                        }}<span
                            v-if="item.defaults.includes('copies')"
                            class="text-slate-400"
                        >
                            ({{ t('board.default_label') }})</span
                        >
                        · {{ item.color ? t('common.color') : t('common.bw')
                        }}<span
                            v-if="item.defaults.includes('color')"
                            class="text-slate-400"
                        >
                            ({{ t('board.default_label') }})</span
                        >
                        · {{ item.paper
                        }}<span v-if="item.duplex">
                            · {{ t('document.duplex') }}</span
                        >
                        <span
                            v-if="item.page_count_unverified"
                            class="ml-1 text-amber-700"
                            >⚠ {{ t('board.unverified') }}</span
                        >
                    </p>

                    <p
                        v-if="
                            item.is_derived &&
                            !item.is_shared_sheet &&
                            membersOf(item.id).length
                        "
                        class="truncate text-slate-500"
                    >
                        ↳
                        {{
                            membersOf(item.id)
                                .map((m) => m.original_name)
                                .join(', ')
                        }}
                    </p>
                    <p v-if="item.from_saved" class="text-violet-700">
                        📁 {{ t('board.from_saved') }}
                    </p>

                    <div
                        v-if="item.warnings.length"
                        class="flex flex-wrap gap-1"
                    >
                        <span
                            v-for="w in item.warnings"
                            :key="w"
                            class="rounded bg-amber-100 px-1.5 py-0.5 text-amber-900"
                            >⚠ {{ t('warnings.' + w) }}</span
                        >
                    </div>
                    <p
                        v-if="statusLabel(item)"
                        class="inline-block rounded px-1.5 py-0.5"
                        :class="statusLabel(item)!.tone"
                    >
                        {{ statusLabel(item)!.text }}
                    </p>

                    <div class="flex flex-wrap items-center gap-1 pt-1">
                        <span class="mr-auto font-medium">{{
                            item.line_total_display
                        }}</span>
                        <button
                            v-if="item.is_derived"
                            type="button"
                            class="rounded border px-2 py-1"
                            :title="t('tools.undo_hint')"
                            :data-test="'undo-' + item.id"
                            @click.stop="undoDerived(item)"
                        >
                            ↩ {{ t('tools.undo') }}
                        </button>
                        <button
                            v-if="
                                item.is_word &&
                                (item.processing_status === 'error' ||
                                    item.print?.status === 'failed')
                            "
                            type="button"
                            class="rounded border px-2 py-1"
                            @click.stop="
                                post(dashboard.items.convert(item.id).url)
                            "
                        >
                            {{ t('tools.reconvert') }}
                        </button>
                        <a
                            v-if="item.urls.digital || item.urls.print"
                            :href="
                                (item.urls.digital ?? item.urls.print) +
                                '&download=1'
                            "
                            class="rounded border px-2 py-1"
                            :title="t('board.download')"
                            :data-test="'download-' + item.id"
                            @click.stop
                            >⬇</a
                        >
                        <button
                            v-if="canEdit(item)"
                            type="button"
                            class="rounded border px-2 py-1"
                            @click.stop="
                                item.type === 'photo_sheet'
                                    ? emit('editPhoto', item)
                                    : emit('editDocument', item)
                            "
                        >
                            {{ t('common.edit') }}
                        </button>
                        <button
                            type="button"
                            :disabled="!item.can_print"
                            class="rounded bg-teal-700 px-2 py-1 text-white disabled:opacity-40"
                            :data-test="'print-' + item.id"
                            @click.stop="printItem(item)"
                        >
                            {{
                                item.print?.status === 'printed'
                                    ? t('board.reprint')
                                    : t('board.print')
                            }}
                        </button>
                    </div>
                </div>
            </li>
        </ul>

        <!-- কাজের তালিকা: manual services (§7.3) -->
        <div
            v-if="workList.length"
            class="mt-2 rounded-lg border border-dashed p-2 text-sm"
            data-test="work-list"
            @click.stop
        >
            <p class="mb-1 text-xs font-semibold text-slate-500">
                {{ t('services.work_list') }}
            </p>
            <ul class="space-y-1">
                <li
                    v-for="item in workList"
                    :key="item.id"
                    class="flex items-center gap-2"
                    :data-test="'service-' + item.id"
                >
                    <input
                        type="checkbox"
                        class="size-4"
                        :checked="item.done"
                        :data-test="'done-' + item.id"
                        @change="
                            setDone(
                                item,
                                ($event.target as HTMLInputElement).checked,
                            )
                        "
                    />
                    <button
                        type="button"
                        class="min-w-0 flex-1 truncate text-left"
                        :class="item.done ? 'text-slate-400 line-through' : ''"
                        @click="emit('editService', item)"
                    >
                        {{ item.original_name }}
                        <span v-if="item.copies > 1"
                            >× {{ localDigits(item.copies) }}</span
                        >
                        <span v-if="item.note" class="text-slate-500">
                            — {{ item.note }}</span
                        >
                    </button>
                    <span class="font-medium">{{
                        item.line_total_display
                    }}</span>
                    <button
                        type="button"
                        class="px-1 text-slate-400"
                        :title="t('common.remove')"
                        @click="removeService(item)"
                    >
                        ✕
                    </button>
                </li>
            </ul>
        </div>

        <footer
            class="mt-3 flex flex-wrap items-center gap-2 border-t pt-2 text-sm"
        >
            <template v-if="!editingTotal">
                <button
                    type="button"
                    class="font-semibold"
                    :title="t('board.set_total')"
                    @click.stop="
                        ((editingTotal = true),
                        (totalInput = String(order.total / 100)))
                    "
                >
                    {{ t('board.total') }} {{ order.total_display
                    }}<span v-if="order.total_overridden">*</span>
                </button>
            </template>
            <span v-else class="flex items-center gap-1" @click.stop>
                <input
                    v-model="totalInput"
                    v-focus
                    type="number"
                    min="0"
                    step="1"
                    class="w-20 rounded border px-1 py-0.5"
                    @keydown.enter="saveTotal()"
                />
                <button
                    type="button"
                    class="rounded border px-2"
                    @click="saveTotal()"
                >
                    ✓
                </button>
                <button
                    type="button"
                    class="rounded border px-2 text-xs"
                    @click="saveTotal(true)"
                >
                    {{ t('board.reset_total') }}
                </button>
            </span>
            <span
                v-if="order.credit_customer"
                class="flex items-center gap-1 rounded px-1.5 py-0.5 text-xs"
                :class="
                    order.credit_customer.over_limit
                        ? 'bg-red-100 text-red-800'
                        : 'bg-amber-100 text-amber-900'
                "
                data-test="credit-badge"
                @click.stop
            >
                {{ t('credit.on_credit') }}: {{ order.credit_customer.name }}
                <button
                    type="button"
                    class="px-0.5"
                    :title="t('credit.remove_from_order')"
                    @click="
                        router.delete(
                            dashboard.orders.uncredit(order.id).url,
                            opts,
                        )
                    "
                >
                    ✕
                </button>
            </span>
            <span class="flex-1" />
            <select
                v-if="services?.length && can('manual_services')"
                class="max-w-28 rounded border px-1 py-1 text-xs"
                :aria-label="t('services.add')"
                data-test="add-service"
                @click.stop
                @change="pickService"
            >
                <option value="">+ {{ t('services.add') }}</option>
                <option v-for="sv in services" :key="sv.id" :value="sv.id">
                    {{ sv.name }}
                </option>
            </select>
            <button
                v-if="order.column === 'new' && printable"
                type="button"
                class="rounded bg-teal-700 px-3 py-1 text-white"
                data-test="print-all"
                @click.stop="printAll"
            >
                {{ t('board.print_all') }}
            </button>
            <button
                v-if="order.payment_status !== 'credit' && can('credit_ledger')"
                type="button"
                class="rounded border px-2 py-1"
                data-test="credit"
                @click.stop="emit('credit', order)"
            >
                {{ t('credit.put_on_credit') }}
            </button>
            <button
                type="button"
                class="rounded border px-2 py-1"
                @click.stop="
                    post(dashboard.orders.paid(order.id).url, {
                        paid: order.payment_status !== 'paid',
                    })
                "
            >
                {{
                    order.payment_status === 'paid'
                        ? t('board.unpaid')
                        : t('board.paid')
                }}
            </button>
            <button
                v-if="order.column !== 'ready'"
                type="button"
                class="rounded border border-teal-600 px-2 py-1 text-teal-700 hover:bg-teal-50"
                :title="t('board.mark_ready_hint')"
                data-test="mark-ready"
                @click.stop="changeStatus('ready')"
            >
                {{ t('board.mark_ready') }}
            </button>
            <button
                v-if="order.column === 'ready'"
                type="button"
                class="rounded bg-slate-800 px-3 py-1 text-white"
                data-test="delivered"
                @click.stop="changeStatus('delivered')"
            >
                {{ t('board.delivered') }}
            </button>
            <button
                v-if="
                    !order.keep_photos &&
                    can('saved_photos') &&
                    order.items.some((i) => i.type === 'photo_sheet')
                "
                type="button"
                class="rounded border border-violet-300 px-2 py-1 text-violet-800 hover:bg-violet-50"
                data-test="keep-photos"
                @click.stop="emit('keepPhotos', order)"
            >
                📁 {{ t('board.keep_photos') }}
            </button>
            <button
                v-if="order.column !== 'ready'"
                type="button"
                class="rounded border px-2 py-1"
                @click.stop="emit('problem', order)"
            >
                {{ t('board.problem') }}
            </button>
            <button
                v-if="order.column === 'ready'"
                type="button"
                class="rounded border px-2 py-1"
                @click.stop="post(dashboard.orders.reprint(order.id).url)"
            >
                {{ t('board.reprint') }}
            </button>
            <button
                type="button"
                class="px-1 text-slate-400"
                :title="t('board.cancel_order')"
                @click.stop="emit('cancel', order)"
            >
                ✕
            </button>
        </footer>
    </article>
</template>
