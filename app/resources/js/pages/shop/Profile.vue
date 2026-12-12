<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import MapPicker from '@/components/dashboard/MapPicker.vue';
import InputError from '@/components/InputError.vue';
import { useFeature } from '@/composables/useFeature';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import shopRoutes from '@/routes/shop';

const can = useFeature();
const props = defineProps<{
    profile: {
        name: string;
        slug: string;
        address: string | null;
        phone: string | null;
        is_open: boolean;
        welcome_message: string | null;
        district: string | null;
        upazila: string | null;
        latitude: number | null;
        longitude: number | null;
        opening_hours: { text?: string } | null;
        logo_url: string | null;
        upload_url: string;
        is_listed: boolean;
        brand_color: string | null;
        directory_url: string | null;
    };
    districts: { slug: string; name: string }[];
}>();

const { t } = useI18n();
const form = useForm({
    name: props.profile.name,
    slug: props.profile.slug,
    address: props.profile.address ?? '',
    phone: props.profile.phone ?? '',
    is_open: props.profile.is_open,
    welcome_message: props.profile.welcome_message ?? '',
    district: props.profile.district ?? '',
    upazila: props.profile.upazila ?? '',
    latitude: props.profile.latitude ?? '',
    longitude: props.profile.longitude ?? '',
    opening_hours: props.profile.opening_hours?.text ?? '',
    logo: null as File | null,
    is_listed: props.profile.is_listed,
    brand_color: props.profile.brand_color ?? '',
});

function submit() {
    form.transform((d) => ({
        ...d,
        latitude: d.latitude === '' ? null : d.latitude,
        longitude: d.longitude === '' ? null : d.longitude,
        opening_hours: d.opening_hours || null,
        brand_color: d.brand_color || null,
    })).post(shopRoutes.profile.update().url, {
        forceFormData: true,
        preserveScroll: true,
    });
}

const fields = ['name', 'slug', 'phone', 'address', 'upazila'] as const;
</script>

<template>
    <Head :title="t('profile.title')" />
    <form class="space-y-4 p-4" @submit.prevent="submit">
        <h1 class="text-xl font-semibold">{{ t('profile.title') }}</h1>
        <p class="text-sm">
            {{ t('profile.link') }}:
            <a
                :href="profile.upload_url"
                target="_blank"
                class="text-teal-700 underline"
                >{{ profile.upload_url }}</a
            >
        </p>
        <div class="flex items-center gap-4">
            <img
                v-if="profile.logo_url"
                :src="profile.logo_url"
                alt=""
                class="size-16 rounded object-cover"
            />
            <p v-if="!can('branding')" class="text-sm text-slate-500">
                {{ t('profile.logo') }}: 🔒 {{ t('banner.locked') }}
            </p>
            <div v-else class="grid gap-1.5">
                <Label for="logo">{{ t('profile.logo') }}</Label>
                <input
                    id="logo"
                    type="file"
                    accept="image/png,image/jpeg,image/webp"
                    @change="
                        form.logo =
                            ($event.target as HTMLInputElement).files?.[0] ??
                            null
                    "
                />
                <InputError :message="form.errors.logo" />
                <Label for="brand-color" class="mt-2">{{
                    t('profile.color')
                }}</Label>
                <div class="flex items-center gap-2">
                    <input
                        id="brand-color"
                        type="color"
                        :value="form.brand_color || '#0f766e'"
                        class="h-9 w-14 rounded border"
                        data-test="brand-color"
                        @input="
                            form.brand_color = (
                                $event.target as HTMLInputElement
                            ).value
                        "
                    />
                    <button
                        v-if="form.brand_color"
                        type="button"
                        class="text-sm text-slate-600 underline"
                        @click="form.brand_color = ''"
                    >
                        {{ t('profile.color_reset') }}
                    </button>
                </div>
                <p class="text-xs text-slate-500">
                    {{ t('profile.color_hint') }}
                </p>
                <InputError :message="form.errors.brand_color" />
            </div>
        </div>
        <div class="grid items-start gap-4 sm:grid-cols-2">
            <div v-for="f in fields" :key="f" class="grid gap-1.5">
                <Label :for="f">{{ t('onboarding.' + f) }}</Label>
                <Input :id="f" v-model="form[f]" />
                <p v-if="f === 'slug'" class="text-xs text-slate-500">
                    {{ t('profile.slug_hint') }}
                </p>
                <InputError :message="form.errors[f]" />
            </div>
            <div class="grid gap-1.5">
                <Label for="district">{{ t('onboarding.district') }}</Label>
                <select
                    id="district"
                    v-model="form.district"
                    class="h-9 rounded-md border px-3 text-sm"
                >
                    <option value=""></option>
                    <option
                        v-for="d in districts"
                        :key="d.slug"
                        :value="d.slug"
                    >
                        {{ d.name }}
                    </option>
                </select>
                <InputError :message="form.errors.district" />
            </div>
            <div class="grid gap-1.5 sm:col-span-2">
                <Label>{{ t('profile.map') }}</Label>
                <MapPicker
                    v-model:lat="form.latitude"
                    v-model:lng="form.longitude"
                />
            </div>
            <div class="grid gap-1.5">
                <Label for="lat">{{ t('profile.lat') }}</Label>
                <Input
                    id="lat"
                    v-model="form.latitude"
                    type="number"
                    step="any"
                />
                <InputError :message="form.errors.latitude" />
            </div>
            <div class="grid gap-1.5">
                <Label for="lng">{{ t('profile.lng') }}</Label>
                <Input
                    id="lng"
                    v-model="form.longitude"
                    type="number"
                    step="any"
                />
                <InputError :message="form.errors.longitude" />
            </div>
        </div>
        <label
            v-if="can('directory')"
            class="flex items-start gap-2 rounded-lg border p-3 text-sm"
        >
            <input
                v-model="form.is_listed"
                type="checkbox"
                class="mt-0.5 size-4"
                data-test="is-listed"
            />
            <span>
                <span class="font-medium">{{ t('profile.listed') }}</span>
                <span class="block text-slate-500">{{
                    t('profile.listed_hint')
                }}</span>
                <a
                    v-if="profile.directory_url"
                    :href="profile.directory_url"
                    target="_blank"
                    class="text-teal-800 underline"
                    >{{ profile.directory_url }}</a
                >
            </span>
        </label>
        <div class="grid gap-1.5">
            <Label for="hours">{{ t('profile.hours') }}</Label>
            <Input id="hours" v-model="form.opening_hours" />
        </div>
        <div class="grid gap-1.5">
            <Label for="welcome">{{ t('profile.welcome') }}</Label>
            <textarea
                id="welcome"
                v-model="form.welcome_message"
                rows="3"
                maxlength="500"
                class="rounded-md border bg-transparent p-2 text-sm"
            />
        </div>
        <label class="flex items-center gap-2 text-sm"
            ><input v-model="form.is_open" type="checkbox" />
            {{ t('profile.is_open') }}</label
        >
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
