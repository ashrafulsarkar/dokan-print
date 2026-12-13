<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Globe } from '@lucide/vue';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();

const page = usePage();
const { t, locale } = useI18n();
// Same page in the other language (the locale middleware reads ?lang=).
const langHref = computed(() => {
    const [path, query = ''] = page.url.split('?');
    const params = new URLSearchParams(query);
    params.set('lang', locale.value === 'bn' ? 'en' : 'bn');

    return `${path}?${params}`;
});
</script>

<template>
    <div
        class="relative flex min-h-svh flex-col items-center justify-center gap-6 bg-background p-6 md:p-10"
    >
        <a
            :href="langHref"
            class="absolute top-4 right-4 inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-sm text-muted-foreground hover:bg-muted hover:text-foreground"
            data-test="auth-lang-switch"
        >
            <Globe class="size-4" />{{ t('common.language') }}
        </a>
        <div class="w-full max-w-sm">
            <div class="flex flex-col gap-8">
                <div class="flex flex-col items-center gap-4">
                    <Link
                        :href="home()"
                        class="flex flex-col items-center gap-2 font-medium"
                    >
                        <AppLogoIcon class="size-12 shadow-sm" />
                        <span class="text-lg font-bold tracking-tight">{{
                            $page.props.name
                        }}</span>
                    </Link>
                    <div class="space-y-2 text-center">
                        <h1 class="text-xl font-medium">{{ title }}</h1>
                        <p class="text-center text-sm text-muted-foreground">
                            {{ description }}
                        </p>
                    </div>
                </div>
                <slot />
            </div>
        </div>
    </div>
</template>
