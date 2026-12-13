<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import shopRoutes from '@/routes/shop';

interface DeviceRow {
    id: number;
    name: string;
    paired: boolean;
    online: boolean;
    paused: boolean;
    pairing_expires_at: string | null;
    agent_version: string | null;
    os: string | null;
    printers: string[];
    last_seen_at: string | null;
    document_printer: string | null;
    photo_printer: string | null;
    color_printer: string | null;
    accepts: string[];
    counter_id: number | null;
}

defineProps<{
    devices: DeviceRow[];
    counters: { id: number; name: string }[];
    pairing: { device_id: number; code: string } | null;
    agent: { version: string | null; download_url: string; server_url: string };
}>();

const { t } = useI18n();
const form = useForm({ name: '' });

function create() {
    form.post(shopRoutes.devices.store().url, {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}

function update(d: DeviceRow) {
    router.put(
        shopRoutes.devices.update(d.id).url,
        {
            name: d.name,
            document_printer: d.document_printer,
            photo_printer: d.photo_printer,
            color_printer: d.color_printer,
            accepts: d.accepts,
            counter_id: d.counter_id,
        },
        { preserveScroll: true },
    );
}

function remove(d: DeviceRow) {
    if (confirm(t('devices.remove_confirm'))) {
        router.delete(shopRoutes.devices.destroy(d.id).url, {
            preserveScroll: true,
        });
    }
}

function newCode(d: DeviceRow) {
    router.post(
        shopRoutes.devices.code(d.id).url,
        {},
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head :title="t('devices.title')" />
    <div class="space-y-6 p-4">
        <h1 class="text-xl font-semibold">{{ t('devices.title') }}</h1>
        <p class="text-sm text-slate-600">{{ t('devices.intro') }}</p>
        <div class="flex flex-wrap items-center gap-3 text-sm">
            <a
                :href="agent.download_url"
                target="_blank"
                class="rounded bg-slate-800 px-4 py-2 text-white"
                >⬇ {{ t('devices.download') }}
                <span v-if="agent.version">v{{ agent.version }}</span></a
            >
            <span
                >{{ t('devices.server') }}:
                <code class="rounded bg-slate-100 px-1 dark:bg-slate-800">{{
                    agent.server_url
                }}</code></span
            >
        </div>

        <div
            v-if="pairing"
            class="rounded-xl border-2 border-teal-600 p-4 text-center"
            data-test="pairing-code"
        >
            <p class="text-sm">{{ t('devices.code_title') }}</p>
            <p class="font-mono text-4xl font-bold tracking-[0.3em]">
                {{ pairing.code }}
            </p>
            <p class="text-xs text-slate-500">
                {{ t('devices.code_hint', { minutes: 10 }) }}
            </p>
        </div>

        <form class="flex gap-2" @submit.prevent="create">
            <Input
                v-model="form.name"
                :placeholder="t('devices.name_placeholder')"
                required
                class="max-w-xs"
            />
            <Button type="submit" :disabled="form.processing"
                >+ {{ t('devices.add') }}</Button
            >
        </form>

        <p v-if="!devices.length" class="text-sm text-slate-500">
            {{ t('devices.none') }}
        </p>
        <div
            v-for="d in devices"
            :key="d.id"
            class="space-y-3 rounded-xl border p-4 text-sm"
        >
            <div class="flex items-center gap-2">
                <input
                    v-model="d.name"
                    class="h-8 flex-1 rounded-md border px-2 text-sm font-medium"
                />
                <span
                    class="rounded-full px-2 py-0.5 text-xs"
                    :class="
                        !d.paired
                            ? 'bg-slate-100'
                            : d.online
                              ? 'bg-teal-100 text-teal-800'
                              : 'bg-red-100 text-red-800'
                    "
                >
                    {{
                        !d.paired
                            ? t('devices.waiting')
                            : d.online
                              ? t('devices.online')
                              : t('devices.offline')
                    }}
                </span>
                <span
                    v-if="d.paused"
                    class="rounded-full bg-amber-100 px-2 py-0.5 text-xs"
                    >{{ t('devices.paused') }}</span
                >
            </div>
            <p v-if="d.paired" class="text-xs text-slate-500">
                {{ d.os }} · v{{ d.agent_version }} ·
                {{ t('devices.last_seen') }}
                {{
                    d.last_seen_at
                        ? new Date(d.last_seen_at).toLocaleString()
                        : '—'
                }}
            </p>
            <button
                v-else
                type="button"
                class="text-teal-700 underline"
                @click="newCode(d)"
            >
                {{ t('devices.new_code') }}
            </button>

            <div v-if="d.paired" class="grid items-start gap-2 sm:grid-cols-3">
                <label
                    v-for="key in [
                        'document_printer',
                        'photo_printer',
                        'color_printer',
                    ] as const"
                    :key="key"
                    class="grid gap-1 text-xs"
                >
                    {{ t('devices.' + key) }}
                    <select v-model="d[key]" class="rounded border p-1 text-sm">
                        <option :value="null">
                            {{ t('devices.system_default') }}
                        </option>
                        <option v-for="p in d.printers" :key="p" :value="p">
                            {{ p }}
                        </option>
                    </select>
                </label>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <span class="text-xs">{{ t('devices.accepts') }}:</span>
                <label class="flex items-center gap-1"
                    ><input
                        v-model="d.accepts"
                        type="checkbox"
                        value="document"
                    />
                    {{ t('upload.document') }}</label
                >
                <label class="flex items-center gap-1"
                    ><input v-model="d.accepts" type="checkbox" value="photo" />
                    {{ t('upload.photo') }}</label
                >
                <label
                    v-if="counters.length"
                    class="flex items-center gap-1 text-xs"
                    >{{ t('counters.move') }}:
                    <select
                        v-model="d.counter_id"
                        class="rounded border p-1 text-sm"
                        data-test="device-counter"
                    >
                        <option :value="null">{{ t('counters.any') }}</option>
                        <option v-for="c in counters" :key="c.id" :value="c.id">
                            {{ c.name }}
                        </option>
                    </select>
                </label>
                <span class="flex-1" />
                <button
                    type="button"
                    class="rounded border px-3 py-1"
                    @click="update(d)"
                >
                    {{ t('common.save') }}
                </button>
                <button
                    type="button"
                    class="rounded border border-red-200 px-3 py-1 text-red-700"
                    @click="remove(d)"
                >
                    {{ t('common.delete') }}
                </button>
            </div>
        </div>
    </div>
</template>
