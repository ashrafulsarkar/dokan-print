<script setup lang="ts">
import { listen } from '@tauri-apps/api/event';
import { openUrl } from '@tauri-apps/plugin-opener';
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { api } from '../api';
import type { Status } from '../api';

const { t, locale } = useI18n();

function toggleLanguage() {
    locale.value = locale.value === 'bn' ? 'en' : 'bn';
    localStorage.setItem('lang', locale.value);
}
const status = ref<Status | null>(null);
const server = ref('https://dokanprint.com');
const code = ref('');
const name = ref('');
const busy = ref(false);
const error = ref('');
const message = ref('');
const printer = ref<string | null>(null);

async function refresh() {
    status.value = await api.status();
    if (!status.value.paired) {
        server.value = status.value.server_url;
        name.value ||= status.value.device_name;
    }
}

const dot = computed(() => {
    const s = status.value?.state;
    if (!status.value?.paired || s?.paused) return 'grey';
    if (!s?.online) return 'red';
    return s.printing ? 'yellow' : 'green';
});

const line = computed(() => {
    const s = status.value?.state;
    if (s?.paused) return t('status.paused');
    if (!s?.online) return s?.last_error ? `${t('status.offline')} (${s.last_error})` : t('status.offline');
    return s.printing ? t('status.printing') : t('status.online');
});

async function pair() {
    busy.value = true;
    error.value = '';
    try {
        await api.pair(server.value, code.value.toUpperCase(), name.value);
        code.value = '';
        await refresh();
    } catch (e) {
        error.value = String(e);
    } finally {
        busy.value = false;
    }
}

async function togglePause() {
    await api.setPaused(!status.value?.state.paused);
    await refresh();
}

async function testPage() {
    message.value = '';
    error.value = '';
    try {
        await api.testPage(printer.value);
        message.value = t('test_ok');
    } catch (e) {
        error.value = String(e);
    }
}

const roles = computed(() => [
    { key: 'photo', printer: status.value?.state.photo_printer ?? null },
    { key: 'document', printer: status.value?.state.document_printer ?? null },
]);

// One printer for both: Glossy / High would make every document glossy too.
const samePrinter = computed(() => status.value?.state.photo_printer === status.value?.state.document_printer);

async function openPreferences(name: string | null) {
    error.value = '';
    try {
        await api.openPrinterPreferences(name);
    } catch (e) {
        error.value = String(e);
    }
}

async function openPrinterSettings() {
    error.value = '';
    try {
        await api.openPrinterSettings();
    } catch (e) {
        error.value = String(e);
    }
}

async function unpair() {
    if (confirm(t('unpair_confirm'))) {
        await api.unpair();
        await refresh();
    }
}

let unlisten: (() => void) | null = null;
onMounted(async () => {
    await refresh();
    unlisten = await listen('agent-event', () => void refresh());
});
onUnmounted(() => unlisten?.());
</script>

<template>
    <main v-if="status">
        <div class="row">
            <h1 class="grow">{{ t('title') }} <span class="muted">v{{ status.version }}</span></h1>
            <button @click="toggleLanguage">{{ t('language') }}</button>
        </div>

        <!-- Pairing (§9.1) -->
        <form v-if="!status.paired" class="card" style="display: grid; gap: 10px" @submit.prevent="pair">
            <h2>{{ t('pair.heading') }}</h2>
            <p class="muted">{{ t('pair.hint') }}</p>
            <label>{{ t('pair.server') }}<input v-model="server" required /></label>
            <label>{{ t('pair.code') }}<input v-model="code" required maxlength="12" autofocus style="font-family: monospace; font-size: 22px; letter-spacing: 4px; text-transform: uppercase" /></label>
            <label>{{ t('pair.name') }}<input v-model="name" required maxlength="60" /></label>
            <p v-if="error" class="error">{{ error }}</p>
            <button class="primary" :disabled="busy">{{ t('pair.submit') }}</button>
        </form>

        <template v-else>
            <div class="card row">
                <span class="dot" :class="dot" />
                <div class="grow">
                    <strong>{{ status.shop_name }}</strong>
                    <div class="muted">{{ line }}</div>
                    <div v-if="status.dry_run" class="muted">{{ t('status.dry_run') }}</div>
                </div>
                <button @click="togglePause">{{ status.state.paused ? t('resume') : t('pause') }}</button>
            </div>

            <div v-if="status.update" class="card row">
                <span class="grow">{{ t('update', { version: status.update[0] }) }}</span>
                <button v-if="status.update[1]" class="primary" @click="openUrl(status.update[1]!)">{{ t('download') }}</button>
            </div>

            <div class="card">
                <h2>{{ t('printers') }}</h2>
                <div v-if="status.state.printers.length" class="row">
                    <select v-model="printer" class="grow" style="width: auto">
                        <option :value="null">—</option>
                        <option v-for="p in status.state.printers" :key="p" :value="p">{{ p }}</option>
                    </select>
                    <button @click="testPage">{{ t('test_page') }}</button>
                </div>
                <p v-else class="muted">{{ t('no_printers') }} <button @click="testPage">{{ t('test_page') }}</button></p>
                <p v-if="message" class="ok">{{ message }}</p>
                <p v-if="error" class="error">{{ error }}</p>
            </div>

            <!-- SumatraPDF cannot choose paper type or quality: the printer's own preferences do. -->
            <div class="card" style="display: grid; gap: 10px">
                <h2>{{ t('quality.heading') }}</h2>
                <div v-for="role in roles" :key="role.key" class="row">
                    <div class="grow">
                        <strong>{{ t(`quality.${role.key}`) }}:</strong> {{ role.printer ?? t('quality.default') }}
                        <div class="muted">{{ t(`quality.${role.key}_hint`) }}</div>
                    </div>
                    <button @click="openPreferences(role.printer)">{{ t('quality.open') }}</button>
                </div>
                <div v-if="samePrinter" class="warn">
                    <p>{{ t('quality.same') }}</p>
                    <button @click="openPrinterSettings">{{ t('quality.add') }}</button>
                </div>
            </div>

            <div class="card">
                <h2>{{ t('today') }}</h2>
                <table v-if="status.jobs.length">
                    <tr v-for="j in status.jobs" :key="j.id">
                        <td>{{ j.at }}</td>
                        <td>{{ t('token') }} {{ j.token_no }}</td>
                        <td>{{ t('kind.' + j.kind) }}</td>
                        <td :class="j.ok ? 'ok' : 'error'">{{ j.ok ? '✓' : '✗ ' + (j.message ?? '') }}</td>
                    </tr>
                </table>
                <p v-else class="muted">{{ t('no_jobs') }}</p>
            </div>

            <div class="row">
                <button @click="api.openCounterFolder()">{{ t('counter_folder') }}</button>
                <span class="grow" />
                <button @click="unpair">{{ t('unpair') }}</button>
            </div>
        </template>
    </main>
</template>
