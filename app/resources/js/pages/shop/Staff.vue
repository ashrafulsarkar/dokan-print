<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import shopRoutes from '@/routes/shop';

/** স্টাফ (§8.7): invite by email; staff work on orders, the owner keeps the settings. */
defineProps<{
    members: {
        id: number;
        name: string;
        email: string;
        role: 'owner' | 'staff';
        is_owner: boolean;
    }[];
    invitations: {
        id: number;
        email: string;
        expires_at: string;
        expired: boolean;
    }[];
}>();
const { t } = useI18n();
const form = useForm({ email: '' });

function invite() {
    form.post(shopRoutes.staff.invite().url, {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}

function removeMember(id: number, name: string) {
    if (confirm(t('staff.confirm_remove', { name }))) {
        router.delete(shopRoutes.staff.destroy(id).url, {
            preserveScroll: true,
        });
    }
}
</script>

<template>
    <Head :title="t('staff.title')" />
    <div class="max-w-2xl space-y-4 p-4">
        <h1 class="text-xl font-semibold">{{ t('staff.title') }}</h1>
        <p class="text-sm text-slate-600">{{ t('staff.intro') }}</p>

        <form class="flex gap-2" @submit.prevent="invite">
            <input
                v-model="form.email"
                type="email"
                required
                class="flex-1 rounded border px-3 py-2"
                :placeholder="t('staff.email_placeholder')"
                data-test="staff-email"
            />
            <button
                type="submit"
                :disabled="form.processing"
                class="rounded bg-teal-700 px-4 text-white"
                data-test="staff-invite"
            >
                {{ t('staff.invite') }}
            </button>
        </form>
        <p v-if="form.errors.email" class="text-sm text-red-700">
            {{ form.errors.email }}
        </p>

        <ul class="divide-y rounded-lg border text-sm">
            <li
                v-for="m in members"
                :key="m.id"
                class="flex items-center gap-3 p-3"
            >
                <div class="min-w-0 flex-1">
                    <p class="font-medium">{{ m.name }}</p>
                    <p class="text-xs text-slate-500">{{ m.email }}</p>
                </div>
                <span
                    class="rounded px-2 py-0.5 text-xs"
                    :class="
                        m.is_owner
                            ? 'bg-teal-100 text-teal-800'
                            : 'bg-slate-100'
                    "
                    >{{ t('staff.roles.' + m.role) }}</span
                >
                <button
                    v-if="!m.is_owner"
                    type="button"
                    class="text-slate-400"
                    :title="t('common.remove')"
                    @click="removeMember(m.id, m.name)"
                >
                    ✕
                </button>
            </li>
            <li
                v-for="i in invitations"
                :key="'i' + i.id"
                class="flex items-center gap-3 p-3 text-slate-500"
            >
                <span class="min-w-0 flex-1">✉ {{ i.email }}</span>
                <span class="text-xs">{{
                    i.expired
                        ? t('staff.invite_expired')
                        : t('staff.invite_pending')
                }}</span>
                <button
                    type="button"
                    class="text-slate-400"
                    @click="
                        router.delete(
                            shopRoutes.staff.invitations.destroy(i.id).url,
                            {
                                preserveScroll: true,
                            },
                        )
                    "
                >
                    ✕
                </button>
            </li>
        </ul>
    </div>
</template>
