<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import InputError from '@/components/InputError.vue';
import PictureInput from '@/components/support/PictureInput.vue';
import supportRoutes from '@/routes/support';

/** One text and an optional picture; the page the shop was on goes along by itself. */
const emit = defineEmits<{ sent: [] }>();
const { t } = useI18n();
const page = usePage();
const categories = ['printing', 'agent', 'orders', 'billing', 'other'];
const form = useForm({
    category: '',
    body: '',
    image: null as File | null,
    page: page.url,
});

function send() {
    form.post(supportRoutes.store().url, {
        onSuccess: () => {
            form.reset();
            emit('sent');
        },
    });
}
</script>

<template>
    <form class="space-y-4" data-test="support-form" @submit.prevent="send">
        <fieldset>
            <legend class="mb-2 text-sm font-medium">
                {{ t('support.category') }}
            </legend>
            <div class="flex flex-wrap gap-2">
                <label
                    v-for="c in categories"
                    :key="c"
                    class="cursor-pointer rounded-full border px-3 py-1.5 text-sm focus-within:ring-2 focus-within:ring-teal-600"
                    :class="
                        form.category === c
                            ? 'border-teal-700 bg-teal-700 text-white'
                            : ''
                    "
                    :data-test="'support-category-' + c"
                >
                    <input
                        v-model="form.category"
                        type="radio"
                        name="category"
                        :value="c"
                        required
                        class="sr-only"
                    />
                    {{ t(`support.categories.${c}`) }}
                </label>
            </div>
            <InputError :message="form.errors.category" />
        </fieldset>
        <div>
            <label for="support-body" class="mb-2 block text-sm font-medium">{{
                t('support.body')
            }}</label>
            <textarea
                id="support-body"
                v-model="form.body"
                required
                maxlength="5000"
                rows="5"
                class="w-full rounded-lg border bg-transparent px-3 py-2 text-base"
                :placeholder="t('support.body_hint')"
                data-test="support-body"
            />
            <InputError :message="form.errors.body" />
        </div>
        <div>
            <PictureInput v-model="form.image" />
            <InputError :message="form.errors.image" />
        </div>
        <button
            type="submit"
            :disabled="form.processing"
            class="w-full rounded-lg bg-teal-700 px-4 py-2.5 font-medium text-white disabled:opacity-60"
            data-test="support-send"
        >
            {{ t('support.send') }}
        </button>
    </form>
</template>
