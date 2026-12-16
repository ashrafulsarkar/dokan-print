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
    id: number | null; // null = not saved yet
    name: { bn: string; en: string };
    width_mm: number | null;
    height_mm: number | null;
    width_px: number;
    height_px: number;
    dpi: number;
    head_height_ratio: number;
    eye_line_ratio: number;
    max_kb: number | null;
    output: 'print' | 'digital' | 'both';
    subject: 'face' | 'signature';
    backgrounds: string[];
    default_copies: number;
    sort_order: number;
    is_active: boolean;
};

const props = defineProps<{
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
const editing = ref<(Preset & { background: string }) | null>(null);
const errors = ref<Record<string, string>>({});

function edit(p: Preset) {
    editing.value = {
        ...JSON.parse(JSON.stringify(p)),
        background: p.backgrounds[0] ?? '#ffffff',
    };
    errors.value = {};
}

function add() {
    edit({
        id: null,
        name: { bn: '', en: '' },
        width_mm: null,
        height_mm: null,
        width_px: 0,
        height_px: 0,
        dpi: 300,
        head_height_ratio: 0.65,
        eye_line_ratio: 0.46,
        max_kb: null,
        output: 'print',
        subject: 'face',
        backgrounds: ['#ffffff'],
        default_copies: 4,
        sort_order: Math.max(0, ...props.presets.map((p) => p.sort_order)) + 1,
        is_active: true,
    });
}

/** A new size: pixels follow from mm and DPI (they can still be changed after). */
function fillPixels(key: string) {
    const p = editing.value;

    if (
        !p ||
        p.id !== null ||
        !['width_mm', 'height_mm', 'dpi'].includes(key)
    ) {
        return;
    }

    if (p.width_mm) {
        p.width_px = Math.round((p.width_mm / 25.4) * p.dpi);
    }

    if (p.height_mm) {
        p.height_px = Math.round((p.height_mm / 25.4) * p.dpi);
    }
}

function save() {
    const p = editing.value!;
    const options = {
        preserveScroll: true,
        onSuccess: () => (editing.value = null),
        onError: (e: Record<string, string>) => (errors.value = e),
    };

    if (p.id === null) {
        router.post(admin.system.presets.store().url, p, options);
    } else {
        router.put(admin.system.presets.update(p.id).url, p, options);
    }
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
            <div class="flex items-center justify-between">
                <h2 class="font-semibold">{{ t('admin.system.presets') }}</h2>
                <button
                    type="button"
                    class="rounded bg-teal-700 px-3 py-1.5 text-sm text-white"
                    data-test="add-preset"
                    @click="add"
                >
                    + {{ t('admin.system.add_preset') }}
                </button>
            </div>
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
                            :key="p.id ?? 0"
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
                                {{
                                    p.width_mm
                                        ? `${p.width_mm}×${p.height_mm} mm`
                                        : '—'
                                }}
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
                <p
                    v-if="editing.id === null"
                    class="text-xs text-slate-500 sm:col-span-3"
                >
                    {{ t('admin.system.new_hint') }}
                </p>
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
                <label v-if="editing.id === null"
                    >{{ t('admin.system.subject') }}
                    <select
                        v-model="editing.subject"
                        class="h-8 w-full rounded-md border px-2 text-sm"
                    >
                        <option value="face">
                            {{ t('admin.system.subject_face') }}
                        </option>
                        <option value="signature">
                            {{ t('admin.system.subject_signature') }}
                        </option>
                    </select>
                </label>
                <label
                    >{{ t('admin.system.background')
                    }}<input
                        v-model="editing.background"
                        type="color"
                        class="h-8 w-full rounded-md border px-1"
                /></label>
                <label v-for="[key, label] in numberFields" :key="key">
                    {{ label.startsWith('admin.') ? t(label) : label }}
                    <input
                        v-model.number="editing[key]"
                        type="number"
                        step="any"
                        @input="fillPixels(key)"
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
