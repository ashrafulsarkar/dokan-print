<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    computed,
    onBeforeUnmount,
    onMounted,
    provide,
    ref,
    toRef,
    watch,
} from 'vue';
import { toast } from 'vue-sonner';
import { useI18n } from 'vue-i18n';
import CardCopyDialog from '@/components/dashboard/CardCopyDialog.vue';
import CreditDialog from '@/components/dashboard/CreditDialog.vue';
import DocumentDialog from '@/components/dashboard/DocumentDialog.vue';
import FileToolsDialog from '@/components/dashboard/FileToolsDialog.vue';
import OrderCard from '@/components/dashboard/OrderCard.vue';
import PhotoEditor from '@/components/dashboard/PhotoEditor.vue';
import KeepPhotosDialog from '@/components/dashboard/KeepPhotosDialog.vue';
import PhotoModelProgress from '@/components/dashboard/PhotoModelProgress.vue';
import PromptDialog from '@/components/dashboard/PromptDialog.vue';
import ServiceDialog from '@/components/dashboard/ServiceDialog.vue';
import { useAutoProcess } from '@/composables/useAutoProcess';
import { useLocalBoard } from '@/composables/useLocalBoard';
import { useSignal } from '@/composables/useSignal';
import { localDigits } from '@/i18n';
import { formatDate } from '@/lib/dates';
import {
    localAgent,
    pickBoard,
    statusChangeKey,
    viaAgent,
} from '@/lib/localAgent';
import type { StatusChange } from '@/lib/localAgent';
import dashboard from '@/routes/dashboard';
import shopRoutes from '@/routes/shop';
import { notify } from '@/lib/pwa';
import type {
    BoardItem,
    BoardOrder,
    CurrentShopProp,
    PresetRules,
    ShopServiceOption,
} from '@/types/dokan';

/** The order screen (§8.1): three columns, live via the shop's signal file. */
const props = defineProps<{
    orders: BoardOrder[];
    signal: { url: string; version: number; push: string | null };
    sync: { seq: number };
    agent: { paired: boolean; online: boolean };
    presets: PresetRules[];
    papers: { document: string[]; photo: string[] };
    savedPhotoDays: number;
    services: ShopServiceOption[];
    counters: { id: number; name: string }[];
}>();

const { t, tm, rt } = useI18n();
const problemPresets = computed(() =>
    (tm('board.problem_presets') as unknown as Parameters<typeof rt>[0][]).map(
        (m) => rt(m),
    ),
);
const page = usePage();
const shop = computed(() => page.props.shop as CurrentShopProp | null);

// Local-first (decision 99): the print agent on this computer keeps its own copy of the
// orders. Whichever copy is newer is shown, so the board keeps working without internet.
const { board: localBoard, refresh: refreshLocal } = useLocalBoard();
const picked = computed(() =>
    pickBoard({ orders: props.orders, seq: props.sync.seq }, localBoard.value),
);
const orders = computed(() => picked.value.orders);

// Counter filter (Phase 5): remembered per computer, so each counter's screen keeps its view.
const counterFilter = ref<number | null>(
    Number(localStorage.getItem('dp-counter-filter')) || null,
);
watch(counterFilter, (v) =>
    localStorage.setItem('dp-counter-filter', v ? String(v) : ''),
);
const visibleOrders = computed(() =>
    counterFilter.value &&
    props.counters.some((c) => c.id === counterFilter.value)
        ? orders.value.filter(
              (o) => !o.counter || o.counter.id === counterFilter.value,
          )
        : orders.value,
);

const columns = ['new', 'printing', 'ready'] as const;
const byColumn = computed(
    () =>
        Object.fromEntries(
            columns.map((c) => [
                c,
                visibleOrders.value.filter((o) => o.column === c),
            ]),
        ) as Record<(typeof columns)[number], BoardOrder[]>,
);
const flat = computed(() => columns.flatMap((c) => byColumn.value[c]));

const selectedId = ref<number | null>(null);
const photoItem = ref<BoardItem | null>(null);
const documentItem = ref<BoardItem | null>(null);
const problemOrder = ref<BoardOrder | null>(null);
const cancelOrder = ref<BoardOrder | null>(null);
const keepPhotosOrder = ref<BoardOrder | null>(null);
const creditOrder = ref<BoardOrder | null>(null);
const serviceAdd = ref<{
    order: BoardOrder;
    service: ShopServiceOption;
} | null>(null);
const serviceItem = ref<BoardItem | null>(null);
const cardCopy = ref<{ order: BoardOrder; items: BoardItem[] } | null>(null);
const fileTools = ref<{ order: BoardOrder; items: BoardItem[] } | null>(null);
const dialogOpen = computed(
    () =>
        !!(
            photoItem.value ||
            documentItem.value ||
            problemOrder.value ||
            cancelOrder.value ||
            keepPhotosOrder.value ||
            creditOrder.value ||
            serviceAdd.value ||
            serviceItem.value ||
            cardCopy.value ||
            fileTools.value
        ),
);
const cards = ref<Record<number, InstanceType<typeof OrderCard>>>({});

// Live updates: reload orders when the signal file changes (§3.1-4).
const { unreachable: serverUnreachable } = useSignal(
    () => props.signal.url,
    props.signal.version,
    () => router.reload({ only: ['orders', 'agent', 'sync'] }),
    () => props.signal.push,
);
useAutoProcess(orders, toRef(props, 'presets'));

// New-order sound and browser notification (§8.1).
const seen = new Set(orders.value.map((o) => o.id));
watch(orders, (list) => {
    const fresh = list.filter((o) => !seen.has(o.id));
    fresh.forEach((o) => seen.add(o.id));
    if (fresh.length) {
        chime();
        if (
            'Notification' in window &&
            Notification.permission === 'granted' &&
            document.hidden
        ) {
            void notify(t('board.new_order_title'), {
                body: t('board.new_order_body', {
                    token: localDigits(fresh[0].token_no),
                }),
                tag: 'new-order',
                icon: '/icons/icon-192.png',
            });
        }
    }
});

function chime() {
    try {
        const ctx = new AudioContext();
        [660, 880].forEach((f, i) => {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.frequency.value = f;
            gain.gain.setValueAtTime(0.15, ctx.currentTime + i * 0.18);
            gain.gain.exponentialRampToValueAtTime(
                0.001,
                ctx.currentTime + i * 0.18 + 0.3,
            );
            osc.connect(gain).connect(ctx.destination);
            osc.start(ctx.currentTime + i * 0.18);
            osc.stop(ctx.currentTime + i * 0.18 + 0.3);
        });
    } catch {
        /* audio needs a first click */
    }
}

// Status changes work without internet too (decision 100): then they wait in the agent's
// queue and the board shows them at once.
const statusRoutes = {
    problem: dashboard.orders.problem,
    ready: dashboard.orders.ready,
    delivered: dashboard.orders.delivered,
    cancel: dashboard.orders.cancel,
};
const changeStatus: StatusChange = (orderId, action, data = {}, onDone) => {
    if (!viaAgent(localBoard.value, serverUnreachable.value)) {
        router.post(statusRoutes[action](orderId).url, data, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => onDone?.(),
        });

        return;
    }
    localAgent
        .act(orderId, action, data)
        .then(() => {
            onDone?.();
            void refreshLocal();
        })
        .catch(() => toast.error(t('board.offline_failed')));
};
provide(statusChangeKey, changeStatus);

function sendProblem(message: string) {
    changeStatus(
        problemOrder.value!.id,
        'problem',
        { message },
        () => (problemOrder.value = null),
    );
}

function sendCancel(reason: string) {
    changeStatus(
        cancelOrder.value!.id,
        'cancel',
        { reason },
        () => (cancelOrder.value = null),
    );
}

function dismissSkipped() {
    void localAgent.clearSkipped().then(refreshLocal);
}

function toggleOpen() {
    router.post(shopRoutes.toggleOpen().url, {}, { preserveScroll: true });
}

// Keyboard shortcuts: ↑↓ select · P print · E edit · D delivered (§8.1).
function onKey(e: KeyboardEvent) {
    const tag = (e.target as HTMLElement)?.tagName;
    if (['INPUT', 'TEXTAREA', 'SELECT'].includes(tag) || dialogOpen.value) {
        return;
    }

    const list = flat.value;
    const index = list.findIndex((o) => o.id === selectedId.value);
    const current = list[index];

    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        const next =
            list[
                Math.min(
                    list.length - 1,
                    Math.max(0, index + (e.key === 'ArrowDown' ? 1 : -1)),
                )
            ];
        selectedId.value = next?.id ?? null;
        document
            .querySelector(`[data-test="order-${next?.token_no}"]`)
            ?.scrollIntoView({ block: 'nearest' });
    } else if (!current) {
        return;
    } else if (e.key === 'p' || e.key === 'P') {
        cards.value[current.id]?.printAll();
    } else if (e.key === 'e' || e.key === 'E') {
        const item = current.items.find(
            (i) => !i.combined_into_id && i.type !== 'manual_service',
        );
        if (item && !item.is_shared_sheet && !item.from_saved) {
            if (item.type === 'photo_sheet') {
                photoItem.value = item;
            } else {
                documentItem.value = item;
            }
        }
    } else if ((e.key === 'd' || e.key === 'D') && current.column === 'ready') {
        changeStatus(current.id, 'delivered');
    }
}

onMounted(() => {
    window.addEventListener('keydown', onKey);
    if ('Notification' in window && Notification.permission === 'default') {
        void Notification.requestPermission();
    }
});
onBeforeUnmount(() => window.removeEventListener('keydown', onKey));
</script>

<template>
    <Head :title="t('board.title')" />
    <div class="flex h-full flex-1 flex-col gap-3 p-3 md:p-4">
        <div class="flex flex-wrap items-center gap-2">
            <h1 class="text-xl font-semibold">{{ t('board.title') }}</h1>
            <button
                v-if="shop"
                type="button"
                class="rounded-full px-3 py-1 text-sm"
                data-test="toggle-open"
                :class="
                    shop.is_open
                        ? 'bg-teal-100 text-teal-800'
                        : 'bg-slate-200 text-slate-700'
                "
                @click="toggleOpen"
            >
                ● {{ shop.is_open ? t('nav.shop_open') : t('nav.shop_closed') }}
            </button>
            <a
                v-if="shop"
                :href="shop.upload_url"
                target="_blank"
                class="text-sm text-teal-700 underline"
                >{{ t('nav.open_page') }}</a
            >
            <span class="ml-auto hidden text-xs text-slate-500 lg:block">{{
                t('board.shortcuts')
            }}</span>
        </div>

        <div
            v-if="serverUnreachable"
            class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900"
            data-test="server-offline"
        >
            ⚠
            {{
                localBoard
                    ? t('board.offline_local', {
                          time: formatDate(localBoard.syncedAt, true),
                      })
                    : t('board.offline_stale')
            }}
        </div>
        <div
            v-if="localBoard?.pending"
            class="rounded-lg bg-sky-50 p-3 text-sm text-sky-900"
            data-test="offline-pending"
        >
            ⏳
            {{
                t('board.offline_pending', {
                    n: localDigits(localBoard.pending),
                })
            }}
        </div>
        <div
            v-if="localBoard?.skipped.length"
            class="flex flex-wrap items-start gap-3 rounded-lg bg-red-50 p-3 text-sm text-red-900"
            data-test="offline-skipped"
        >
            <ul class="min-w-0 flex-1 space-y-1">
                <li v-for="s in localBoard.skipped" :key="s.client_ref">
                    ⚠
                    {{
                        t('board.offline_skipped', {
                            token: s.token_no ? localDigits(s.token_no) : '?',
                            action: t('board.offline_action.' + s.action),
                            reason: t(
                                'board.offline_reason.' +
                                    ([
                                        'closed',
                                        'cancelled',
                                        'delivered',
                                        'missing',
                                    ].includes(s.reason)
                                        ? s.reason
                                        : 'other'),
                            ),
                        })
                    }}
                </li>
            </ul>
            <button
                type="button"
                class="rounded border border-red-300 px-2 py-1"
                @click="dismissSkipped"
            >
                {{ t('board.offline_dismiss') }}
            </button>
        </div>
        <div
            v-if="!agent.paired"
            class="flex items-center gap-3 rounded-lg bg-sky-50 p-3 text-sm text-sky-900"
        >
            {{ t('board.agent_unpaired') }}
            <Link
                :href="shopRoutes.devices().url"
                class="font-semibold underline"
                >{{ t('board.pair_now') }}</Link
            >
        </div>
        <div
            v-else-if="!agent.online && !serverUnreachable"
            class="rounded-lg bg-red-50 p-3 text-sm text-red-900"
            data-test="agent-offline"
        >
            ⚠ {{ t('board.agent_offline') }}
        </div>

        <PhotoModelProgress />

        <div
            v-if="counters.length"
            class="flex flex-wrap gap-2 text-sm"
            data-test="counter-filter"
        >
            <button
                v-for="c in [
                    { id: null, name: t('counters.all') },
                    ...counters,
                ]"
                :key="c.id ?? 'all'"
                type="button"
                class="rounded-full border px-3 py-1"
                :class="
                    counterFilter === c.id
                        ? 'border-teal-700 bg-teal-700 text-white'
                        : 'bg-white dark:bg-slate-900'
                "
                @click="counterFilter = c.id"
            >
                {{ c.name }}
            </button>
        </div>

        <div class="grid flex-1 gap-3 lg:grid-cols-3">
            <section
                v-for="col in columns"
                :key="col"
                class="flex min-h-40 flex-col rounded-xl bg-slate-100 p-2 dark:bg-slate-800/50"
                :data-test="'column-' + col"
            >
                <h2
                    class="mb-2 flex items-center justify-between px-1 font-semibold"
                >
                    {{ t('board.' + col) }}
                    <span
                        class="rounded-full bg-white px-2 text-sm dark:bg-slate-900"
                        >{{ localDigits(byColumn[col].length) }}</span
                    >
                </h2>
                <div class="space-y-2">
                    <OrderCard
                        v-for="order in byColumn[col]"
                        :key="order.id"
                        :ref="
                            (el) => {
                                if (el)
                                    cards[order.id] = el as InstanceType<
                                        typeof OrderCard
                                    >;
                            }
                        "
                        :order="order"
                        :presets="presets"
                        :photo-papers="papers.photo"
                        :selected="selectedId === order.id"
                        :services="services"
                        :counters="counters"
                        @select="selectedId = order.id"
                        @edit-photo="(item) => (photoItem = item)"
                        @edit-document="(item) => (documentItem = item)"
                        @problem="(o) => (problemOrder = o)"
                        @cancel="(o) => (cancelOrder = o)"
                        @credit="(o) => (creditOrder = o)"
                        @keep-photos="(o) => (keepPhotosOrder = o)"
                        @add-service="
                            (o, service) => (serviceAdd = { order: o, service })
                        "
                        @edit-service="(item) => (serviceItem = item)"
                        @card-copy="
                            (o, items) => (cardCopy = { order: o, items })
                        "
                        @tools="(o, items) => (fileTools = { order: o, items })"
                    />
                    <p
                        v-if="!byColumn[col].length"
                        class="py-6 text-center text-sm text-slate-400"
                    >
                        {{ t('board.empty') }}
                    </p>
                </div>
            </section>
        </div>
    </div>

    <PhotoEditor
        v-if="photoItem"
        :item="photoItem"
        :presets="presets"
        @close="photoItem = null"
    />
    <DocumentDialog
        v-if="documentItem"
        :item="documentItem"
        :papers="papers.document"
        @close="documentItem = null"
    />
    <PromptDialog
        v-if="problemOrder"
        :title="t('board.problem_title')"
        :presets="problemPresets"
        @close="problemOrder = null"
        @submit="sendProblem"
    />
    <KeepPhotosDialog
        v-if="keepPhotosOrder"
        :order="keepPhotosOrder"
        :days="savedPhotoDays"
        @close="keepPhotosOrder = null"
    />
    <CreditDialog
        v-if="creditOrder"
        :order="creditOrder"
        @close="creditOrder = null"
    />
    <ServiceDialog
        v-if="serviceAdd"
        :order="serviceAdd.order"
        :service="serviceAdd.service"
        @close="serviceAdd = null"
    />
    <ServiceDialog
        v-if="serviceItem"
        :item="serviceItem"
        @close="serviceItem = null"
    />
    <CardCopyDialog
        v-if="cardCopy"
        :order="cardCopy.order"
        :items="cardCopy.items"
        @close="cardCopy = null"
    />
    <FileToolsDialog
        v-if="fileTools"
        :order="fileTools.order"
        :items="fileTools.items"
        @close="fileTools = null"
    />
    <PromptDialog
        v-if="cancelOrder"
        :title="t('board.cancel_reason')"
        @close="cancelOrder = null"
        @submit="sendCancel"
    />
</template>
