<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import AuthLayout from '@/layouts/auth/AuthSimpleLayout.vue';

/** Pages give lang keys (defineOptions cannot call t()); plain text passes through. */
const { title = '', description = '' } = defineProps<{
    title?: string;
    description?: string;
}>();
const { t, te } = useI18n();
const tr = (s: string) => (s && te(s) ? t(s) : s);
const shownTitle = computed(() => tr(title));
const shownDescription = computed(() => tr(description));
</script>

<template>
    <AuthLayout :title="shownTitle" :description="shownDescription">
        <slot />
    </AuthLayout>
</template>
