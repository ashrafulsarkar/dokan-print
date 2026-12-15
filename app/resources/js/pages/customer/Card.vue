<script setup lang="ts">
import { IdCard } from '@lucide/vue';
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import CardSides from '@/components/card/CardSides.vue';
import CustomerShell from '@/components/customer/CustomerShell.vue';
import { findCard } from '@/lib/cardFind';
import { isPage } from '@/lib/cardGeometry';
import type { Pt } from '@/lib/cardGeometry';
import { csrfToken } from '@/lib/chunkedUpload';
import { rememberOrder } from '@/lib/recentOrders';
import customer from '@/routes/customer';
import type { ShopBrand } from '@/types/dokan';

/**
 * NID / card copy from the customer's phone: photograph both sides, place the corners,
 * and the shop receives one A4 page with the card at its real size, ready to print.
 */
const props = defineProps<{
    shop: {
        name: string;
        slug: string;
        brand: ShopBrand;
        accepting: boolean;
        phone_required: boolean;
    };
    counters: { id: number; name: string }[];
    counterId: number | null;
    turnstileSiteKey: string | null;
}>();
const { t } = useI18n();

const kinds = ['nid', 'birth', 'student', 'license', 'passport'] as const;
const kind = ref<(typeof kinds)[number]>('nid');
const copies = ref(1);
const color = ref(false);
const phone = ref('');
const note = ref('');
const counterId = ref<number | null>(props.counterId);
const errors = ref<Record<string, string>>({});
const sending = ref(false);
const editor = ref<InstanceType<typeof CardSides> | null>(null);

/** Light corner finding on the phone; the customer fixes the corners if it misses. */
async function detect(
    canvas: HTMLCanvasElement,
): Promise<[Pt, Pt, Pt, Pt] | null> {
    const ctx = canvas.getContext('2d');

    return ctx
        ? findCard(ctx.getImageData(0, 0, canvas.width, canvas.height))
        : null;
}

// Bot check like the upload page, only when the server has a site key.
const turnstileToken = ref<string | null>(null);
const turnstileBox = ref<HTMLElement | null>(null);

onMounted(() => {
    if (!props.turnstileSiteKey) {
        return;
    }

    const script = document.createElement('script');
    script.src =
        'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
    script.async = true;
    script.onload = () => {
        if (window.turnstile && turnstileBox.value) {
            window.turnstile.render(turnstileBox.value, {
                sitekey: props.turnstileSiteKey,
                appearance: 'interaction-only',
                callback: (token: string) => (turnstileToken.value = token),
            });
        }
    };
    document.head.appendChild(script);
});

async function send() {
    if (!editor.value?.ready()) {
        errors.value = {
            front: t(isPage(kind.value) ? 'card.need_page' : 'card.need_front'),
        };

        return;
    }

    sending.value = true;
    errors.value = {};

    try {
        const { front, back } = await editor.value.files();
        const body = new FormData();
        body.append('kind', kind.value);
        body.append('front', front!);

        if (back) {
            body.append('back', back);
        }

        body.append('copies', String(copies.value || 1));
        body.append('color', color.value ? '1' : '0');

        for (const [k, v] of Object.entries({
            phone: phone.value,
            note: note.value,
            counter_id: counterId.value,
            turnstile_token: turnstileToken.value,
        })) {
            if (v !== null && v !== '') {
                body.append(k, String(v));
            }
        }

        const res = await fetch(customer.card.store(props.shop.slug).url, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': csrfToken() ?? '',
            },
            credentials: 'same-origin',
            body,
        });
        const data = await res.json().catch(() => ({}));

        if (!res.ok) {
            errors.value = Object.fromEntries(
                Object.entries(
                    (data.errors ?? {
                        front: [data.message ?? t('upload.failed')],
                    }) as Record<string, string[]>,
                ).map(([k, v]) => [k, v[0]]),
            );

            return;
        }

        rememberOrder({
            public_id: data.public_id,
            token_no: data.token_no,
            shop: props.shop.name,
            status_url: data.status_url,
            at: new Date().toISOString(),
        });
        window.location.href = data.status_url;
    } catch (e) {
        console.warn('[card]', e);
        errors.value = { front: t('upload.failed') };
    } finally {
        sending.value = false;
    }
}
</script>

<template>
    <CustomerShell
        :title="t('card.title')"
        :shop-name="shop.name"
        :shop-slug="shop.slug"
        :brand="shop.brand"
    >
        <div class="space-y-5 text-left">
            <div>
                <h1 class="text-xl font-semibold">
                    <IdCard
                        class="mr-1 inline size-[1.2em] align-[-0.2em] text-teal-700 dark:text-teal-300"
                        aria-hidden="true"
                    />{{ t('card.title') }}
                </h1>
                <p class="text-sm text-slate-600 dark:text-slate-300">
                    {{ t(isPage(kind) ? 'card.intro_page' : 'card.intro') }}
                </p>
            </div>

            <p
                v-if="!shop.accepting"
                class="rounded-lg bg-amber-50 p-3 text-amber-900"
            >
                {{ t('upload.unavailable') }}
            </p>

            <section class="space-y-2">
                <h2 class="text-sm font-semibold">{{ t('card.kind') }}</h2>
                <div class="flex flex-wrap gap-2" data-test="card-kinds">
                    <button
                        v-for="k in kinds"
                        :key="k"
                        type="button"
                        class="rounded-full border px-3 py-1.5 text-sm"
                        :class="
                            kind === k
                                ? 'border-teal-700 bg-teal-700 text-white'
                                : 'bg-white dark:bg-slate-900'
                        "
                        @click="kind = k"
                    >
                        {{ t('nid.kinds.' + k) }}
                    </button>
                </div>
            </section>

            <p
                class="rounded-lg bg-sky-50 p-3 text-sm text-sky-900 dark:bg-sky-950/40 dark:text-sky-100"
            >
                💡 {{ t(isPage(kind) ? 'card.tips_page' : 'card.tips') }}
            </p>

            <CardSides ref="editor" :detect="detect" :kind="kind" />

            <p class="text-xs text-slate-500">
                {{
                    t(
                        isPage(kind)
                            ? 'card.a4_note_page'
                            : kind === 'passport'
                              ? 'card.a4_note_passport'
                              : 'card.a4_note',
                    )
                }}
            </p>

            <section
                class="space-y-3 rounded-xl border bg-white p-3 dark:bg-slate-900"
            >
                <div v-if="counters.length" class="flex flex-wrap gap-2">
                    <button
                        v-for="c in counters"
                        :key="c.id"
                        type="button"
                        class="rounded-full border px-3 py-1 text-sm"
                        :class="
                            counterId === c.id
                                ? 'border-teal-700 bg-teal-700 text-white'
                                : ''
                        "
                        @click="counterId = counterId === c.id ? null : c.id"
                    >
                        {{ c.name }}
                    </button>
                </div>
                <div class="flex flex-wrap items-end gap-4">
                    <label class="block text-sm"
                        >{{ t('card.copies') }}
                        <input
                            v-model.number="copies"
                            type="number"
                            min="1"
                            max="50"
                            class="mt-1 block w-24 rounded-lg border p-2 dark:bg-slate-800"
                            data-test="card-copies"
                        />
                    </label>
                    <label class="flex items-center gap-2 pb-2 text-sm">
                        <input v-model="color" type="checkbox" class="size-4" />
                        {{ t('card.color') }}
                    </label>
                </div>
                <label class="block text-sm"
                    >{{ t('upload.phone') }}
                    <span
                        v-if="!shop.phone_required"
                        class="text-xs text-slate-500"
                        >({{ t('common.optional') }})</span
                    >
                    <input
                        v-model="phone"
                        type="tel"
                        inputmode="tel"
                        placeholder="01XXXXXXXXX"
                        class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                        data-test="card-phone"
                    />
                    <span v-if="errors.phone" class="text-xs text-red-700">{{
                        errors.phone
                    }}</span>
                </label>
                <label class="block text-sm"
                    >{{ t('upload.note') }}
                    <input
                        v-model="note"
                        maxlength="500"
                        class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                    />
                </label>
            </section>

            <div ref="turnstileBox" />
            <p
                v-if="Object.keys(errors).length"
                class="text-sm text-red-700"
                data-test="card-errors"
            >
                {{ Object.values(errors)[0] }}
            </p>

            <button
                type="button"
                class="w-full rounded-xl py-3 text-lg font-semibold text-white disabled:opacity-50"
                :style="{ background: shop.brand.color }"
                :disabled="sending || !shop.accepting"
                data-test="card-send"
                @click="send"
            >
                {{ sending ? t('upload.submitting') : t('card.send') }}
            </button>
        </div>
    </CustomerShell>
</template>
