<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import onboarding from '@/routes/onboarding';

defineProps<{ districts: { slug: string; name: string }[] }>();
const { t } = useI18n();
const form = useForm({
    name: '',
    slug: '',
    phone: '',
    address: '',
    district: '',
    upazila: '',
});

function submit() {
    form.post(onboarding.shop.store().url);
}
</script>

<template>
    <Head :title="t('onboarding.title')" />
    <div class="mb-4 text-center">
        <h1 class="text-xl font-semibold">{{ t('onboarding.title') }}</h1>
        <p class="text-sm text-muted-foreground">
            {{ t('onboarding.subtitle') }}
        </p>
    </div>
    <form class="grid gap-4" @submit.prevent="submit">
        <div class="grid gap-1.5">
            <Label for="name">{{ t('onboarding.name') }}</Label>
            <Input id="name" v-model="form.name" required autofocus />
            <InputError :message="form.errors.name" />
        </div>
        <div class="grid gap-1.5">
            <Label for="slug">{{ t('onboarding.slug') }}</Label>
            <div class="flex items-center gap-1 text-sm text-muted-foreground">
                /s/<Input
                    id="slug"
                    v-model="form.slug"
                    :placeholder="t('onboarding.slug_hint')"
                />
            </div>
            <InputError :message="form.errors.slug" />
        </div>
        <div class="grid gap-1.5">
            <Label for="phone">{{ t('onboarding.phone') }}</Label>
            <Input id="phone" v-model="form.phone" type="tel" />
            <InputError :message="form.errors.phone" />
        </div>
        <div class="grid gap-1.5">
            <Label for="address">{{ t('onboarding.address') }}</Label>
            <Input id="address" v-model="form.address" />
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div class="grid gap-1.5">
                <Label for="district">{{ t('onboarding.district') }}</Label>
                <select
                    id="district"
                    v-model="form.district"
                    class="h-9 rounded-md border px-2 text-sm"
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
            </div>
            <div class="grid gap-1.5">
                <Label for="upazila">{{ t('onboarding.upazila') }}</Label>
                <Input id="upazila" v-model="form.upazila" />
            </div>
        </div>
        <Button type="submit" :disabled="form.processing">{{
            t('onboarding.submit')
        }}</Button>
    </form>
</template>
