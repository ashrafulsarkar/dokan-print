<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import { login, logout, register } from '@/routes';
import invitations from '@/routes/invitations';

/** The staff invitation link (§8.7). */
const props = defineProps<{
    token: string;
    valid: boolean;
    email: string | null;
    shop: string | null;
    signed_in_as: string | null;
    matches: boolean;
}>();
const { t } = useI18n();

function accept() {
    router.post(invitations.accept(props.token).url);
}
</script>

<template>
    <Head :title="t('invitation.title')" />
    <div class="space-y-4 text-center text-sm" data-test="invitation">
        <template v-if="!valid">
            <p class="text-base">{{ t('invitation.invalid') }}</p>
        </template>
        <template v-else>
            <p class="text-base">
                {{ t('invitation.text', { shop: shop ?? '' }) }}
            </p>
            <p class="text-slate-500">{{ t('invitation.for', { email }) }}</p>

            <button
                v-if="matches"
                type="button"
                class="w-full rounded bg-teal-700 py-2.5 text-white"
                data-test="invitation-accept"
                @click="accept"
            >
                {{ t('invitation.accept') }}
            </button>
            <template v-else-if="signed_in_as">
                <p class="rounded bg-amber-50 p-3 text-amber-900">
                    {{ t('invitation.wrong_account', { email: signed_in_as }) }}
                </p>
                <Link
                    :href="logout().url"
                    method="post"
                    as="button"
                    class="w-full rounded border py-2"
                    >{{ t('invitation.sign_out') }}</Link
                >
            </template>
            <div v-else class="flex flex-col gap-2">
                <Link
                    :href="login().url"
                    class="rounded bg-teal-700 py-2.5 text-white"
                    >{{ t('invitation.sign_in') }}</Link
                >
                <Link :href="register().url" class="rounded border py-2.5">{{
                    t('invitation.register')
                }}</Link>
            </div>
        </template>
    </div>
</template>
