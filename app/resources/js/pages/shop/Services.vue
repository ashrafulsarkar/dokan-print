<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import shopRoutes from '@/routes/shop';

interface ServiceRow {
    id: number;
    name: string;
    description: string | null;
    price: number | null;
    requires_file: boolean;
    is_active: boolean;
}

/** ম্যানুয়াল সার্ভিস (§7.3, §8.3): lamination, binding, typing, online forms… */
defineProps<{ services: ServiceRow[] }>();
const { t, tm, rt } = useI18n();
const examples = () =>
    (tm('services.examples') as unknown as Parameters<typeof rt>[0][]).map(
        (m) => rt(m),
    );

const blank = () => ({
    name: '',
    description: '',
    price: '' as string | number,
    requires_file: false,
    is_active: true,
});
const form = useForm(blank());
const editingId = ref<number | null>(null);

function startEdit(s: ServiceRow) {
    editingId.value = s.id;
    form.defaults({
        name: s.name,
        description: s.description ?? '',
        price: s.price ?? '',
        requires_file: s.requires_file,
        is_active: s.is_active,
    });
    form.reset();
}

function cancel() {
    editingId.value = null;
    form.defaults(blank());
    form.reset();
}

function submit() {
    const data = (d: ReturnType<typeof blank>) => ({
        ...d,
        price: d.price === '' ? null : Number(d.price),
    });
    form.transform(data);

    if (editingId.value) {
        form.put(shopRoutes.services.update(editingId.value).url, {
            preserveScroll: true,
            onSuccess: cancel,
        });
    } else {
        form.post(shopRoutes.services.store().url, {
            preserveScroll: true,
            onSuccess: cancel,
        });
    }
}

function remove(s: ServiceRow) {
    if (confirm(t('services.confirm_delete', { name: s.name }))) {
        router.delete(shopRoutes.services.destroy(s.id).url, {
            preserveScroll: true,
        });
    }
}
</script>

<template>
    <Head :title="t('services.title')" />
    <div class="space-y-4 p-4">
        <h1 class="text-xl font-semibold">{{ t('services.title') }}</h1>
        <p class="text-sm text-slate-600">{{ t('services.intro') }}</p>

        <form
            class="grid gap-2 rounded-lg border p-3 text-sm sm:grid-cols-2"
            data-test="service-form"
            @submit.prevent="submit"
        >
            <input
                v-model="form.name"
                required
                list="service-examples"
                class="h-9 rounded-md border px-3 text-sm"
                :placeholder="t('services.name')"
                data-test="service-name"
            />
            <datalist id="service-examples">
                <option v-for="e in examples()" :key="e" :value="e" />
            </datalist>
            <input
                v-model="form.price"
                type="number"
                min="0"
                step="0.5"
                class="h-9 rounded-md border px-3 text-sm"
                :placeholder="t('services.price_placeholder')"
                data-test="service-form-price"
            />
            <input
                v-model="form.description"
                class="h-9 rounded-md border px-3 text-sm sm:col-span-2"
                :placeholder="t('services.description')"
            />
            <label class="flex items-center gap-2">
                <input v-model="form.requires_file" type="checkbox" />
                {{ t('services.requires_file') }}
            </label>
            <label class="flex items-center gap-2">
                <input v-model="form.is_active" type="checkbox" />
                {{ t('services.active') }}
            </label>
            <div class="flex gap-2 sm:col-span-2">
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="rounded bg-teal-700 px-4 py-2 text-white"
                    data-test="service-form-save"
                >
                    {{
                        editingId ? t('common.save') : '+ ' + t('services.add')
                    }}
                </button>
                <button
                    v-if="editingId"
                    type="button"
                    class="rounded border px-3"
                    @click="cancel"
                >
                    {{ t('common.cancel') }}
                </button>
            </div>
        </form>

        <ul class="divide-y rounded-lg border text-sm">
            <li
                v-for="s in services"
                :key="s.id"
                class="flex items-center gap-3 p-3"
                :class="s.is_active ? '' : 'opacity-50'"
            >
                <div class="min-w-0 flex-1">
                    <p class="font-medium">
                        {{ s.name }}
                        <span v-if="s.requires_file" title="📎">📎</span>
                    </p>
                    <p v-if="s.description" class="text-xs text-slate-500">
                        {{ s.description }}
                    </p>
                </div>
                <span class="font-medium">{{
                    s.price !== null ? '৳' + s.price : t('services.negotiable')
                }}</span>
                <button
                    type="button"
                    class="rounded border px-2 py-1"
                    @click="startEdit(s)"
                >
                    {{ t('common.edit') }}
                </button>
                <button type="button" class="text-slate-400" @click="remove(s)">
                    ✕
                </button>
            </li>
            <li v-if="!services.length" class="p-6 text-center text-slate-400">
                {{ t('services.empty') }}
            </li>
        </ul>
    </div>
</template>
