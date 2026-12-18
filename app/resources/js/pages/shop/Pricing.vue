<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { Button } from '@/components/ui/button';
import shopRoutes from '@/routes/shop';

interface Rule {
    service: string;
    paper: string | null;
    duplex: boolean;
    min_qty: number;
    price: number;
}
interface PresetRow {
    id: number;
    name: string;
    size: string;
    enabled: boolean;
    price_override: number | null;
}

const props = defineProps<{
    rules: Rule[];
    presets: PresetRow[];
    defaults: {
        default_photo_preset_id: number | null;
        default_photo_copies: number;
        default_photo_paper: string;
        default_photo_background: string;
        default_doc_copies: number;
        default_doc_color: boolean;
        default_doc_paper: string;
    };
    settings: Record<string, unknown> & {
        accept_photos: boolean;
        accept_documents: boolean;
        accept_cv: boolean;
        accept_card: boolean;
        phone_required: boolean;
        auto_print_documents: boolean;
        auto_print_max_pages: number;
        auto_print_color: boolean;
        auto_print_photos: boolean;
        photo_pricing_mode: string;
        upload_original_photo: boolean;
        min_order_total: number;
    };
}>();

const { t } = useI18n();
const services = ['bw_page', 'color_page', 'photo', 'nid_copy'];

const form = useForm({
    rules: props.rules.map((r) => ({ ...r })),
    presets: props.presets.map((p) => ({
        id: p.id,
        enabled: p.enabled,
        price_override: p.price_override,
    })),
    shop_defaults: { ...props.defaults },
    settings: {
        accept_photos: props.settings.accept_photos,
        accept_documents: props.settings.accept_documents,
        accept_cv: props.settings.accept_cv,
        accept_card: props.settings.accept_card,
        phone_required: props.settings.phone_required,
        auto_print_documents: props.settings.auto_print_documents,
        auto_print_max_pages: props.settings.auto_print_max_pages,
        auto_print_color: props.settings.auto_print_color,
        auto_print_photos: props.settings.auto_print_photos,
        photo_pricing_mode: props.settings.photo_pricing_mode,
        upload_original_photo: props.settings.upload_original_photo,
        min_order_total: props.settings.min_order_total,
    },
});

function addRule() {
    form.rules.push({
        service: 'bw_page',
        paper: null,
        duplex: false,
        min_qty: 1,
        price: 0,
    });
}

function submit() {
    form.transform(({ shop_defaults, ...rest }) => ({
        ...rest,
        defaults: shop_defaults,
    })).put(shopRoutes.pricing.update().url, { preserveScroll: true });
}

const toggles = [
    'accept_photos',
    'accept_documents',
    'accept_cv',
    'accept_card',
    'phone_required',
    'auto_print_documents',
    'auto_print_color',
    'auto_print_photos',
    'upload_original_photo',
] as const;
const toggleLabel: Record<string, string> = {
    accept_photos: 'pricing.accept_photos',
    accept_documents: 'pricing.accept_documents',
    accept_cv: 'pricing.accept_cv',
    accept_card: 'pricing.accept_card',
    phone_required: 'pricing.phone_required',
    auto_print_documents: 'pricing.auto_print',
    auto_print_color: 'pricing.auto_print_color',
    auto_print_photos: 'pricing.auto_print_photos',
    upload_original_photo: 'pricing.upload_original',
};
</script>

<template>
    <Head :title="t('pricing.title')" />
    <form class="space-y-8 p-4" @submit.prevent="submit">
        <h1 class="text-xl font-semibold">{{ t('pricing.title') }}</h1>

        <section class="space-y-2">
            <h2 class="font-semibold">{{ t('pricing.prices') }}</h2>
            <table class="w-full text-sm">
                <thead class="text-left text-slate-500">
                    <tr>
                        <th class="p-1">{{ t('pricing.service') }}</th>
                        <th class="p-1">{{ t('pricing.paper') }}</th>
                        <th class="p-1">{{ t('pricing.duplex') }}</th>
                        <th class="p-1">{{ t('pricing.min_qty') }}</th>
                        <th class="p-1">{{ t('pricing.price') }}</th>
                        <th />
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(rule, i) in form.rules" :key="i">
                        <td class="p-1">
                            <select
                                v-model="rule.service"
                                class="w-full rounded border p-1"
                            >
                                <option
                                    v-for="s in services"
                                    :key="s"
                                    :value="s"
                                >
                                    {{ t('pricing.services.' + s) }}
                                </option>
                            </select>
                        </td>
                        <td class="p-1">
                            <select
                                v-model="rule.paper"
                                class="rounded border p-1"
                            >
                                <option :value="null">
                                    {{ t('pricing.any') }}
                                </option>
                                <option
                                    v-for="p in ['A4', 'Legal', 'Letter', '4R']"
                                    :key="p"
                                    :value="p"
                                >
                                    {{ p }}
                                </option>
                            </select>
                        </td>
                        <td class="p-1">
                            <input v-model="rule.duplex" type="checkbox" />
                        </td>
                        <td class="p-1">
                            <input
                                v-model.number="rule.min_qty"
                                type="number"
                                min="1"
                                class="w-20 rounded border p-1"
                            />
                        </td>
                        <td class="p-1">
                            <input
                                v-model.number="rule.price"
                                type="number"
                                min="0"
                                step="0.5"
                                class="w-24 rounded border p-1"
                                data-test="rule-price"
                            />
                        </td>
                        <td class="p-1">
                            <button
                                type="button"
                                class="text-slate-400"
                                @click="form.rules.splice(i, 1)"
                            >
                                ✕
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
            <button
                type="button"
                class="text-sm text-teal-700 underline"
                @click="addRule"
            >
                + {{ t('pricing.add_rule') }}
            </button>
        </section>

        <section class="space-y-2">
            <h2 class="font-semibold">{{ t('pricing.presets') }}</h2>
            <div
                v-for="(p, i) in form.presets"
                :key="p.id"
                class="flex items-center gap-3 text-sm"
            >
                <input v-model="p.enabled" type="checkbox" />
                <span class="w-48"
                    >{{ presets[i].name }}
                    <span class="text-slate-500">{{
                        presets[i].size
                    }}</span></span
                >
                <input
                    v-model.number="p.price_override"
                    type="number"
                    min="0"
                    step="0.5"
                    :placeholder="t('pricing.price_override')"
                    class="w-36 rounded border p-1"
                />
            </div>
        </section>

        <section class="grid items-start gap-3 text-sm sm:grid-cols-2">
            <h2 class="font-semibold sm:col-span-2">
                {{ t('pricing.defaults') }}
            </h2>
            <label class="flex justify-between gap-2"
                >{{ t('pricing.default_preset') }}
                <select
                    v-model="form.shop_defaults.default_photo_preset_id"
                    class="rounded border p-1"
                >
                    <option
                        v-for="p in presets.filter(
                            (x) =>
                                form.presets.find((f) => f.id === x.id)
                                    ?.enabled,
                        )"
                        :key="p.id"
                        :value="p.id"
                    >
                        {{ p.name }}
                    </option>
                </select>
            </label>
            <label class="flex justify-between gap-2"
                >{{ t('pricing.default_photo_copies')
                }}<input
                    v-model.number="form.shop_defaults.default_photo_copies"
                    type="number"
                    min="1"
                    max="50"
                    class="w-20 rounded border p-1"
            /></label>
            <label class="flex justify-between gap-2"
                >{{ t('pricing.default_photo_paper')
                }}<select
                    v-model="form.shop_defaults.default_photo_paper"
                    class="rounded border p-1"
                >
                    <option>4R</option>
                    <option>A4</option>
                </select></label
            >
            <label class="flex justify-between gap-2"
                >{{ t('pricing.default_background')
                }}<input
                    v-model="form.shop_defaults.default_photo_background"
                    type="color"
            /></label>
            <label class="flex justify-between gap-2"
                >{{ t('pricing.default_doc_copies')
                }}<input
                    v-model.number="form.shop_defaults.default_doc_copies"
                    type="number"
                    min="1"
                    max="50"
                    class="w-20 rounded border p-1"
            /></label>
            <label class="flex justify-between gap-2"
                >{{ t('pricing.default_doc_color')
                }}<input
                    v-model="form.shop_defaults.default_doc_color"
                    type="checkbox"
            /></label>
            <label class="flex justify-between gap-2"
                >{{ t('pricing.default_doc_paper')
                }}<select
                    v-model="form.shop_defaults.default_doc_paper"
                    class="rounded border p-1"
                >
                    <option>A4</option>
                    <option>Legal</option>
                    <option>Letter</option>
                </select></label
            >
        </section>

        <section class="grid items-start gap-3 text-sm sm:grid-cols-2">
            <h2 class="font-semibold sm:col-span-2">
                {{ t('pricing.settings') }}
            </h2>
            <label
                v-for="key in toggles"
                :key="key"
                class="flex justify-between gap-2"
                >{{ t(toggleLabel[key])
                }}<input v-model="form.settings[key]" type="checkbox"
            /></label>
            <label class="flex justify-between gap-2"
                >{{ t('pricing.auto_print_max')
                }}<input
                    v-model.number="form.settings.auto_print_max_pages"
                    type="number"
                    min="1"
                    max="500"
                    class="w-20 rounded border p-1"
            /></label>
            <label class="flex justify-between gap-2"
                >{{ t('pricing.photo_mode') }}
                <select
                    v-model="form.settings.photo_pricing_mode"
                    class="rounded border p-1"
                >
                    <option value="per_sheet">
                        {{ t('pricing.per_sheet') }}
                    </option>
                    <option value="per_copy">
                        {{ t('pricing.per_copy') }}
                    </option>
                </select>
            </label>
            <label class="flex justify-between gap-2"
                >{{ t('pricing.min_total')
                }}<input
                    v-model.number="form.settings.min_order_total"
                    type="number"
                    min="0"
                    class="w-24 rounded border p-1"
            /></label>
        </section>

        <p v-if="Object.keys(form.errors).length" class="text-sm text-red-700">
            {{ Object.values(form.errors)[0] }}
        </p>
        <div class="flex items-center gap-3">
            <Button type="submit" :disabled="form.processing">{{
                t('common.save')
            }}</Button>
            <span
                v-if="form.recentlySuccessful"
                class="text-sm text-teal-700"
                >{{ t('common.saved') }}</span
            >
        </div>
    </form>
</template>
