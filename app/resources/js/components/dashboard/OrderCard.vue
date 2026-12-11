<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { localDigits } from '@/i18n';
import dashboard from '@/routes/dashboard';
import type { BoardItem, BoardOrder, PresetRules } from '@/types/dokan';

const props = defineProps<{
    order: BoardOrder;
    presets: PresetRules[];
    photoPapers: string[];
    selected: boolean;
}>();
const emit = defineEmits<{
    editPhoto: [item: BoardItem];
    editDocument: [item: BoardItem];
    problem: [order: BoardOrder];
    cancel: [order: BoardOrder];
    select: [];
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

function post(url: string, data: Record<string, unknown> = {}) {
    router.post(url, data as never, opts);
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
                v-if="order.payment_status === 'paid'"
                class="rounded bg-teal-100 px-1.5 py-0.5 text-xs text-teal-800"
                >{{ t('board.paid') }}</span
            >
        </header>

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

        <ul class="mt-2 space-y-2">
            <li
                v-for="item in order.items"
                :key="item.id"
                class="flex gap-2 rounded-lg border p-2"
                :data-test="'item-' + item.id"
            >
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
                        v-if="item.type === 'photo_sheet'"
                        class="flex flex-wrap items-center gap-1"
                    >
                        <select
                            :value="item.preset_id"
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

                    <div class="flex items-center gap-1 pt-1">
                        <span class="mr-auto font-medium">{{
                            item.line_total_display
                        }}</span>
                        <button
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
            <span class="flex-1" />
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
                v-if="order.column === 'ready'"
                type="button"
                class="rounded bg-slate-800 px-3 py-1 text-white"
                data-test="delivered"
                @click.stop="post(dashboard.orders.delivered(order.id).url)"
            >
                {{ t('board.delivered') }}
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
