<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { billing } from '@/routes';
import shopRoutes from '@/routes/shop';

/** Counters inside one shop (Phase 5): own QR link and print computers, one board. */
interface CounterRow {
    id: number;
    name: string;
    is_active: boolean;
    url: string;
    qr_svg: string;
    devices: string[];
}

const props = defineProps<{
    allowed: boolean;
    counters: CounterRow[];
    shared_devices: string[];
}>();
const { t } = useI18n();
const form = useForm({ name: '' });

function add() {
    form.post(shopRoutes.counters.store().url, {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}

function save(c: CounterRow) {
    router.put(
        shopRoutes.counters.update(c.id).url,
        { name: c.name, is_active: c.is_active },
        { preserveScroll: true },
    );
}

function remove(c: CounterRow) {
    if (confirm(t('counters.delete_confirm'))) {
        router.delete(shopRoutes.counters.destroy(c.id).url, {
            preserveScroll: true,
        });
    }
}

const activeCount = () => props.counters.filter((c) => c.is_active).length;
</script>

<template>
    <Head :title="t('counters.title')" />
    <div class="space-y-4 p-4">
        <div>
            <h1 class="text-xl font-semibold">{{ t('counters.title') }}</h1>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">
                {{ t('counters.intro') }}
            </p>
        </div>

        <p
            v-if="!allowed"
            class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900"
        >
            {{ t('counters.locked') }}
            <Link :href="billing()" class="underline">{{
                t('nav.billing')
            }}</Link>
        </p>

        <template v-else>
            <form class="flex gap-2" @submit.prevent="add">
                <input
                    v-model="form.name"
                    required
                    maxlength="40"
                    :placeholder="t('counters.placeholder')"
                    class="flex-1 rounded border px-3 py-2"
                    data-test="counter-name"
                />
                <button
                    type="submit"
                    class="rounded bg-teal-700 px-4 py-2 text-white"
                    :disabled="form.processing"
                >
                    {{ t('counters.add') }}
                </button>
            </form>

            <p
                v-if="activeCount() < 2"
                class="rounded bg-sky-50 p-2 text-sm text-sky-900"
            >
                {{ t('counters.need_two') }}
            </p>
            <p v-if="shared_devices.length" class="text-sm text-slate-600">
                {{ t('counters.shared', { names: shared_devices.join(', ') }) }}
            </p>
        </template>

        <div
            v-for="c in counters"
            :key="c.id"
            class="flex flex-col gap-3 rounded-lg border p-3 sm:flex-row"
            data-test="counter-row"
        >
            <!-- qr_svg is generated server-side by bacon-qr-code from the counter's own URL -->
            <div
                class="w-32 shrink-0 rounded border bg-white p-1"
                v-html="c.qr_svg"
            />
            <div class="min-w-0 flex-1 space-y-2">
                <div class="flex flex-wrap items-center gap-2">
                    <input
                        v-model="c.name"
                        maxlength="40"
                        class="h-8 flex-1 rounded-md border px-2 text-sm"
                        :disabled="!allowed"
                    />
                    <label class="flex items-center gap-1 text-sm">
                        <input
                            v-model="c.is_active"
                            type="checkbox"
                            :disabled="!allowed"
                        />
                        {{ t('counters.active') }}
                    </label>
                </div>
                <a
                    :href="c.url"
                    target="_blank"
                    class="block text-sm break-all text-teal-700 underline"
                    >{{ c.url }}</a
                >
                <p class="text-xs text-slate-500">
                    {{
                        c.devices.length
                            ? t('counters.devices', {
                                  names: c.devices.join(', '),
                              })
                            : t('counters.no_devices')
                    }}
                </p>
                <div class="flex gap-2 text-sm">
                    <button
                        v-if="allowed"
                        type="button"
                        class="rounded border px-3 py-1"
                        @click="save(c)"
                    >
                        {{ t('counters.save') }}
                    </button>
                    <button
                        type="button"
                        class="rounded border border-red-300 px-3 py-1 text-red-700"
                        @click="remove(c)"
                    >
                        {{ t('counters.delete') }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
