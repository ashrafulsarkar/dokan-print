<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { LifeBuoy } from '@lucide/vue';
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import NewTicketForm from '@/components/support/NewTicketForm.vue';
import {
    Dialog,
    DialogDescription,
    DialogHeader,
    DialogScrollContent,
    DialogTitle,
} from '@/components/ui/dialog';
import { localDigits } from '@/i18n';
import { support } from '@/routes';
import admin from '@/routes/admin';
import type { CurrentShopProp } from '@/types/dokan';

/**
 * Bottom right on every dashboard page. A shop writes a new ticket from it (or goes to its
 * tickets when an answer is waiting); the super admin goes to the tickets of all shops.
 */
const { t } = useI18n();
const page = usePage();
const open = ref(false);
const isAdmin = computed(() => page.props.auth.user?.is_super_admin === true);
const shop = computed(() => page.props.shop as CurrentShopProp | null);
const waiting = computed(() => Number(page.props.supportWaiting ?? 0));
const hidden = computed(
    () =>
        (!isAdmin.value && !shop.value) ||
        page.url.startsWith('/dashboard/support') ||
        page.url.startsWith('/admin/support'),
);
const looks =
    'fixed right-4 bottom-4 z-40 flex items-center gap-2 rounded-full bg-teal-700 p-3 text-sm font-medium text-white shadow-lg hover:bg-teal-800 focus-visible:ring-2 focus-visible:ring-teal-600 focus-visible:ring-offset-2 focus-visible:outline-none sm:px-4 print:hidden';
</script>

<template>
    <template v-if="!hidden">
        <Link
            v-if="isAdmin || waiting"
            :href="isAdmin ? admin.support() : support()"
            :class="looks"
            :aria-label="t('support.title')"
            data-test="support-button"
        >
            <LifeBuoy class="size-5" />
            <span class="hidden sm:inline">{{
                isAdmin ? t('support.title') : t('support.new_answer')
            }}</span>
            <span
                v-if="waiting"
                class="absolute -top-1 -right-1 min-w-5 rounded-full bg-red-600 px-1.5 text-center text-xs leading-5"
                data-test="support-waiting"
                >{{ localDigits(waiting) }}</span
            >
        </Link>
        <button
            v-else
            type="button"
            :class="looks"
            :aria-label="t('support.button')"
            data-test="support-button"
            @click="open = true"
        >
            <LifeBuoy class="size-5" />
            <span class="hidden sm:inline">{{ t('support.button') }}</span>
        </button>
    </template>
    <Dialog v-model:open="open">
        <DialogScrollContent>
            <DialogHeader>
                <DialogTitle>{{ t('support.button') }}</DialogTitle>
                <DialogDescription>{{ t('support.intro') }}</DialogDescription>
            </DialogHeader>
            <NewTicketForm @sent="open = false" />
            <Link
                :href="support()"
                class="text-center text-sm text-teal-800 underline dark:text-teal-300"
                @click="open = false"
                >{{ t('support.mine') }}</Link
            >
        </DialogScrollContent>
    </Dialog>
</template>
