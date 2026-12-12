<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { onBeforeUnmount, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { localDigits } from '@/i18n';
import shopRoutes from '@/routes/shop';

/**
 * Telegram link and WhatsApp number (§17 ফেজ ৪). WhatsApp uses Meta's Embedded Signup:
 * the Facebook SDK opens a popup, the popup posts the WABA and phone number ids back to
 * this window, and FB.login returns a one-time code that the server trades for a token.
 */
const props = defineProps<{
    telegram_url: string | null;
    sms: { configured: boolean; enabled: boolean; used: number; limit: number };
    whatsapp: {
        signup: { app_id: string; config_id: string; version: string } | null;
        account: {
            display_phone: string | null;
            verified_name: string | null;
            coexistence: boolean;
        } | null;
    };
}>();
const { t } = useI18n();

const copied = ref(false);
const message = ref('');
const form = useForm({
    code: '',
    waba_id: '',
    phone_number_id: '',
    coexistence: false,
});

async function copyLink() {
    if (!props.telegram_url) {
        return;
    }

    await navigator.clipboard.writeText(props.telegram_url);
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
}

type FacebookSdk = {
    init(options: Record<string, unknown>): void;
    login(
        callback: (response: { authResponse?: { code?: string } }) => void,
        options: Record<string, unknown>,
    ): void;
};
type FbWindow = Window & { FB?: FacebookSdk; fbAsyncInit?: () => void };

function loadSdk(appId: string, version: string): Promise<FacebookSdk> {
    const w = window as FbWindow;

    if (w.FB) {
        return Promise.resolve(w.FB);
    }

    return new Promise((resolve, reject) => {
        w.fbAsyncInit = () => {
            w.FB!.init({
                appId,
                autoLogAppEvents: true,
                xfbml: false,
                version,
            });
            resolve(w.FB!);
        };
        const script = document.createElement('script');
        script.src = 'https://connect.facebook.net/en_US/sdk.js';
        script.async = true;
        script.crossOrigin = 'anonymous';
        script.onerror = () => reject(new Error('sdk'));
        document.body.appendChild(script);
    });
}

function submitIfReady() {
    if (form.code && form.waba_id && form.phone_number_id) {
        form.post(shopRoutes.channels.whatsapp.connect().url, {
            preserveScroll: true,
            onFinish: () => form.reset(),
        });
    }
}

function onPopupMessage(event: MessageEvent) {
    if (!event.origin.endsWith('facebook.com')) {
        return;
    }

    try {
        const data =
            typeof event.data === 'string'
                ? JSON.parse(event.data)
                : event.data;

        if (data?.type !== 'WA_EMBEDDED_SIGNUP') {
            return;
        }

        if (String(data.event).startsWith('FINISH')) {
            form.waba_id = String(data.data?.waba_id ?? '');
            form.phone_number_id = String(data.data?.phone_number_id ?? '');
            form.coexistence =
                data.event === 'FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING';
            submitIfReady();
        } else if (data.event === 'CANCEL') {
            message.value = t('channels.cancelled');
        }
    } catch {
        // not a signup message
    }
}

window.addEventListener('message', onPopupMessage);
onBeforeUnmount(() => window.removeEventListener('message', onPopupMessage));

const starting = ref(false);

async function connect() {
    const signup = props.whatsapp.signup;

    if (!signup) {
        return;
    }

    message.value = '';
    starting.value = true;

    try {
        const fb = await loadSdk(signup.app_id, signup.version);
        fb.login(
            (response) => {
                starting.value = false;

                if (response.authResponse?.code) {
                    form.code = response.authResponse.code;
                    submitIfReady();
                } else {
                    message.value = t('channels.cancelled');
                }
            },
            {
                config_id: signup.config_id,
                response_type: 'code',
                override_default_response_type: true,
                extras: {
                    setup: {},
                    featureType: 'whatsapp_business_app_onboarding',
                    sessionInfoVersion: '3',
                },
            },
        );
    } catch {
        starting.value = false;
        message.value = t('channels.cancelled');
    }
}

function toggleSms(event: Event) {
    router.put(
        shopRoutes.channels.sms().url,
        { enabled: (event.target as HTMLInputElement).checked },
        { preserveScroll: true },
    );
}

function disconnect() {
    if (confirm(t('channels.disconnect_confirm'))) {
        router.delete(shopRoutes.channels.whatsapp.disconnect().url, {
            preserveScroll: true,
        });
    }
}
</script>

<template>
    <Head :title="t('channels.title')" />
    <div class="max-w-xl space-y-6 p-4">
        <div>
            <h1 class="text-xl font-semibold">{{ t('channels.title') }}</h1>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">
                {{ t('channels.intro') }}
            </p>
        </div>

        <section class="space-y-2 rounded-lg border p-4">
            <h2 class="font-semibold">{{ t('channels.telegram') }}</h2>
            <template v-if="telegram_url">
                <p class="text-sm text-slate-600 dark:text-slate-300">
                    {{ t('channels.telegram_hint') }}
                </p>
                <div class="flex flex-wrap items-center gap-2">
                    <a
                        :href="telegram_url"
                        target="_blank"
                        class="text-sm break-all text-sky-700 underline"
                        data-test="telegram-link"
                        >{{ telegram_url }}</a
                    >
                    <button
                        type="button"
                        class="rounded border px-3 py-1 text-sm"
                        @click="copyLink"
                    >
                        {{ copied ? t('channels.copied') : t('channels.copy') }}
                    </button>
                </div>
            </template>
            <p v-else class="text-sm text-slate-500">
                {{ t('channels.telegram_off') }}
            </p>
        </section>

        <section class="space-y-2 rounded-lg border p-4">
            <h2 class="font-semibold">{{ t('channels.sms') }}</h2>
            <template v-if="sms.configured">
                <p class="text-sm text-slate-600 dark:text-slate-300">
                    {{ t('channels.sms_hint') }}
                </p>
                <label class="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        :checked="sms.enabled"
                        data-test="sms-toggle"
                        @change="toggleSms"
                    />
                    {{ t('channels.sms_toggle') }}
                </label>
                <p class="text-sm" data-test="sms-usage">
                    {{
                        sms.limit < 0
                            ? t('channels.sms_unlimited', {
                                  used: localDigits(sms.used),
                              })
                            : t('channels.sms_usage', {
                                  used: localDigits(sms.used),
                                  limit: localDigits(sms.limit),
                              })
                    }}
                </p>
            </template>
            <p v-else class="text-sm text-slate-500">
                {{ t('channels.sms_off') }}
            </p>
        </section>

        <section class="space-y-2 rounded-lg border p-4">
            <h2 class="font-semibold">{{ t('channels.whatsapp') }}</h2>
            <template v-if="whatsapp.account">
                <p class="text-sm" data-test="whatsapp-connected">
                    {{
                        t('channels.connected_as', {
                            phone:
                                whatsapp.account.display_phone ??
                                whatsapp.account.verified_name ??
                                '',
                        })
                    }}
                </p>
                <p
                    v-if="whatsapp.account.coexistence"
                    class="text-sm text-slate-500"
                >
                    {{ t('channels.coexistence') }}
                </p>
                <button
                    type="button"
                    class="rounded border border-red-300 px-3 py-1 text-sm text-red-700"
                    @click="disconnect"
                >
                    {{ t('channels.disconnect') }}
                </button>
            </template>
            <template v-else-if="whatsapp.signup">
                <p class="text-sm text-slate-600 dark:text-slate-300">
                    {{ t('channels.whatsapp_hint') }}
                </p>
                <button
                    type="button"
                    class="rounded bg-green-700 px-4 py-2 text-sm text-white disabled:opacity-60"
                    :disabled="starting || form.processing"
                    @click="connect"
                >
                    {{
                        starting || form.processing
                            ? t('channels.connecting')
                            : t('channels.connect')
                    }}
                </button>
                <p v-if="form.errors.code" class="text-sm text-red-700">
                    {{ form.errors.code }}
                </p>
                <p v-if="message" class="text-sm text-amber-700">
                    {{ message }}
                </p>
            </template>
            <p v-else class="text-sm text-slate-500">
                {{ t('channels.whatsapp_off') }}
            </p>
        </section>
    </div>
</template>
