<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AuditList from '@/components/admin/AuditList.vue';
import { formatDate } from '@/lib/dates';
import admin from '@/routes/admin';
import type { AuditEntry } from '@/types/dokan';

/** System (§11.6): photo sizes, failed jobs with retry, scheduler health, audit log. */
type Preset = {
    id: number;
    slug: string;
    name: { bn: string; en: string };
    width_mm: number;
    height_mm: number;
    width_px: number;
    height_px: number;
    dpi: number;
    head_height_ratio: number;
    eye_line_ratio: number;
    max_kb: number | null;
    output: 'print' | 'digital' | 'both';
    default_copies: number;
    sort_order: number;
    is_active: boolean;
};

defineProps<{
    presets: Preset[];
    failedJobs: {
        uuid: string;
        queue: string;
        job: string;
        error: string;
        failed_at: string;
    }[];
    lastCronAt: string | null;
    cronLate: boolean;
    audit: AuditEntry[];
}>();
const { t } = useI18n();
const editing = ref<Preset | null>(null);
const errors = ref<Record<string, string>>({});

function edit(p: Preset) {
    editing.value = JSON.parse(JSON.stringify(p));
    errors.value = {};
}

function save() {
    const p = editing.value!;
    router.put(admin.system.presets.update(p.id).url, p, {
        preserveScroll: true,
        onSuccess: () => (editing.value = null),
        onError: (e) => (errors.value = e),
    });
}

const numberFields = [
    ['width_mm', 'mm W'],
    ['height_mm', 'mm H'],
    ['width_px', 'px W'],
    ['height_px', 'px H'],
    ['dpi', 'admin.system.dpi'],
    ['head_height_ratio', 'admin.system.head'],
    ['eye_line_ratio', 'admin.system.eye'],
    ['max_kb', 'admin.system.max_kb'],
    ['default_copies', 'admin.system.copies'],
    ['sort_order', 'admin.system.order'],
] as const;
</script>

<template>
    <Head :title="t('admin.nav.system')" />
    <div class="space-y-6 p-4">
        <h1 class="text-xl font-semibold">{{ t('admin.nav.system') }}</h1>

        <p
            class="rounded p-2 text-sm"
            :class="
                cronLate ? 'bg-red-50 text-red-900' : 'bg-teal-50 text-teal-900'
            "
        >
            {{ t('admin.system.cron') }}:
            <template v-if="!lastCronAt">{{ t('admin.cron_never') }}</template>
            <template v-else-if="cronLate">{{ t('admin.cron_late') }}</template>
            <template v-else>{{
                t('admin.cron_ok', { at: formatDate(lastCronAt, true) })
            }}</template>
        </p>

        <section class="space-y-2">
            <h2 class="font-semibold">{{ t('admin.system.presets') }}</h2>
            <div class="overflow-x-auto rounded-lg border">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 text-left dark:bg-slate-800">
                        <tr>
                            <th class="p-2"></th>
                            <th class="p-2">{{ t('admin.system.size') }}</th>
                            <th class="p-2">{{ t('admin.system.pixels') }}</th>
                            <th class="p-2">{{ t('admin.system.output') }}</th>
                            <th class="p-2"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="p in presets"
                            :key="p.id"
                            class="border-t"
                            :class="p.is_active ? '' : 'opacity-50'"
                        >
                            <td class="p-2">
                                {{ p.name.bn }}
                                <span class="text-xs text-slate-500">{{
                                    p.name.en
                                }}</span>
                            </td>
                            <td class="p-2 whitespace-nowrap">
                                {{ p.width_mm }}×{{ p.height_mm }} mm
                            </td>
                            <td class="p-2 whitespace-nowrap">
                                {{ p.width_px }}×{{ p.height_px }} @{{ p.dpi }}
                            </td>
                            <td class="p-2">
                                {{ p.output
                                }}<span v-if="p.max_kb">
                                    · ≤{{ p.max_kb }}KB</span
                                >
                            </td>
                            <td class="p-2 text-right">
                                <button
                                    type="button"
                                    class="text-teal-800 underline"
                                    @click="edit(p)"
                                >
                                    {{ t('common.edit') }}
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <form
                v-if="editing"
                class="grid gap-2 rounded-xl border p-4 text-sm sm:grid-cols-3"
                @submit.prevent="save"
            >
                <label
                    >{{ t('admin.plans.name_bn')
                    }}<input
                        v-model="editing.name.bn"
                        required
                        class="h-8 w-full rounded-md border px-2 text-sm"
                /></label>
                <label
                    >{{ t('admin.plans.name_en')
                    }}<input
                        v-model="editing.name.en"
                        required
                        class="h-8 w-full rounded-md border px-2 text-sm"
                /></label>
                <label
                    >{{ t('admin.system.output') }}
                    <select
                        v-model="editing.output"
                        class="h-8 w-full rounded-md border px-2 text-sm"
                    >
                        <option
                            v-for="o in ['print', 'digital', 'both']"
                            :key="o"
                            :value="o"
                        >
                            {{ o }}
                        </option>
                    </select>
                </label>
                <label v-for="[key, label] in numberFields" :key="key">
                    {{ label.startsWith('admin.') ? t(label) : label }}
                    <input
                        v-model.number="editing[key]"
                        type="number"
                        step="any"
                        class="h-8 w-full rounded-md border px-2 text-sm"
                    />
                    <span class="text-xs text-red-700">{{ errors[key] }}</span>
                </label>
                <label class="flex items-center gap-2"
                    ><input v-model="editing.is_active" type="checkbox" />
                    {{ t('admin.plans.active') }}</label
                >
                <div class="flex gap-2 sm:col-span-3">
                    <button
                        type="submit"
                        class="rounded bg-teal-700 px-4 py-1.5 text-white"
                    >
                        {{ t('common.save') }}
                    </button>
                    <button
                        type="button"
                        class="rounded border px-4 py-1.5"
                        @click="editing = null"
                    >
                        {{ t('common.cancel') }}
                    </button>
                </div>
            </form>
        </section>

        <section class="space-y-2">
            <h2 class="font-semibold">{{ t('admin.system.failed_jobs') }}</h2>
            <ul class="divide-y rounded-lg border text-sm">
                <li
                    v-for="j in failedJobs"
                    :key="j.uuid"
                    class="flex flex-wrap items-start gap-2 p-2"
                >
                    <div class="min-w-0 flex-1">
                        <span class="font-mono text-xs font-semibold">{{
                            j.job
                        }}</span>
                        <span class="text-xs text-slate-500">
                            · {{ j.queue }} ·
                            {{ formatDate(j.failed_at, true) }}</span
                        >
                        <p class="text-xs break-all text-red-800">
                            {{ j.error }}
                        </p>
                    </div>
                    <button
                        type="button"
                        class="rounded bg-slate-800 px-2 py-1 text-xs text-white"
                        @click="
                            router.post(
                                admin.system.jobs.retry(j.uuid).url,
                                {},
                                { preserveScroll: true },
                            )
                        "
                    >
                        {{ t('admin.system.retry') }}
                    </button>
                    <button
                        type="button"
                        class="rounded border px-2 py-1 text-xs"
                        @click="
                            router.delete(
                                admin.system.jobs.forget(j.uuid).url,
                                { preserveScroll: true },
                            )
                        "
                    >
                        {{ t('admin.system.forget') }}
                    </button>
                </li>
                <li
                    v-if="!failedJobs.length"
                    class="p-4 text-center text-slate-400"
                >
                    {{ t('admin.system.no_failed') }}
                </li>
            </ul>
        </section>

        <section class="space-y-2">
            <h2 class="font-semibold">{{ t('admin.system.audit') }}</h2>
            <AuditList :entries="audit" />
        </section>
    </div>
</template>
