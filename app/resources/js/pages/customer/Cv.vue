<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import CustomerShell from '@/components/customer/CustomerShell.vue';
import CvForm from '@/components/cv/CvForm.vue';
import { csrfToken } from '@/lib/chunkedUpload';
import type { CvData } from '@/lib/cv';
import { cvFormData, emptyCv } from '@/lib/cv';
import { rememberOrder } from '@/lib/recentOrders';
import customer from '@/routes/customer';
import type { ShopBrand } from '@/types/dokan';

/**
 * CV builder on the customer's phone (Phase 5). The draft stays only on this phone
 * (localStorage); the server makes the PDF, and it reaches the shop as an order.
 */
const props = defineProps<{
    shop: { name: string; slug: string; brand: ShopBrand; accepting: boolean };
    counters: { id: number; name: string }[];
    turnstileSiteKey: string | null;
}>();
const { t, locale } = useI18n();

const draftKey = `dp-cv-${props.shop.slug}`;
const saved = localStorage.getItem(draftKey);
const cv = ref<CvData>(
    saved
        ? { ...emptyCv('bn'), ...JSON.parse(saved) }
        : emptyCv(locale.value === 'en' ? 'en' : 'bn'),
);
watch(cv, (v) => localStorage.setItem(draftKey, JSON.stringify(v)), {
    deep: true,
});

const photo = ref<File | null>(null);
const copies = ref(1);
const phone = ref('');
const note = ref('');
const counterId = ref<number | null>(null);
const errors = ref<Record<string, string>>({});
const sending = ref(false);
const form = ref<InstanceType<typeof CvForm> | null>(null);

// Bot check like the upload page, only when the shop's server has a site key.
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
    if (!form.value) {
        return;
    }

    sending.value = true;
    errors.value = {};

    try {
        const res = await fetch(customer.cv.store(props.shop.slug).url, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': csrfToken() ?? '',
            },
            credentials: 'same-origin',
            body: cvFormData(form.value.trimmed(), photo.value, {
                copies: copies.value,
                phone: phone.value,
                note: note.value,
                counter_id: counterId.value,
                turnstile_token: turnstileToken.value,
            }),
        });
        const data = await res.json().catch(() => ({}));

        if (!res.ok) {
            errors.value = Object.fromEntries(
                Object.entries(
                    (data.errors ?? {
                        cv: [data.message ?? t('upload.failed')],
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
    } finally {
        sending.value = false;
    }
}
</script>

<template>
    <CustomerShell
        :title="t('cv.page_title')"
        :shop-name="shop.name"
        :shop-slug="shop.slug"
        :brand="shop.brand"
    >
        <div class="space-y-5">
            <div>
                <h1 class="text-xl font-semibold">{{ t('cv.page_title') }}</h1>
                <p class="text-sm text-slate-600 dark:text-slate-300">
                    {{ t('cv.intro') }}
                </p>
            </div>

            <p
                v-if="!shop.accepting"
                class="rounded-lg bg-amber-50 p-3 text-amber-900"
            >
                {{ t('upload.unavailable') }}
            </p>

            <CvForm
                ref="form"
                v-model="cv"
                v-model:photo="photo"
                :preview-url="customer.cv.preview(shop.slug).url"
                :errors="errors"
            />

            <section
                class="space-y-2 rounded-lg border bg-white p-3 text-left dark:bg-slate-900"
            >
                <h2 class="font-semibold">{{ t('cv.order') }}</h2>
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
                <label class="block text-sm"
                    >{{ t('cv.copies') }}
                    <input
                        v-model.number="copies"
                        type="number"
                        min="1"
                        max="50"
                        class="mt-1 w-24 rounded-lg border p-2 dark:bg-slate-800"
                    />
                </label>
                <label class="block text-sm"
                    >{{ t('upload.phone') }}
                    <input
                        v-model="phone"
                        type="tel"
                        inputmode="tel"
                        placeholder="01XXXXXXXXX"
                        class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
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
                data-test="cv-errors"
            >
                {{ Object.values(errors)[0] }}
            </p>

            <button
                type="button"
                class="w-full rounded-xl bg-teal-700 py-3 text-lg font-semibold text-white disabled:opacity-50"
                :disabled="sending || !cv.name.trim() || !shop.accepting"
                data-test="cv-send"
                @click="send"
            >
                {{ sending ? t('upload.submitting') : t('cv.send') }}
            </button>
        </div>
    </CustomerShell>
</template>
