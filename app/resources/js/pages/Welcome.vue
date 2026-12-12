<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { dashboard, login, pricing, register } from '@/routes';
import directory from '@/routes/directory';

const { t, tm, rt } = useI18n();
const points = computed(() =>
    (tm('welcome.points') as unknown as Parameters<typeof rt>[0][]).map((m) =>
        rt(m),
    ),
);
</script>

<template>
    <Head :title="t('welcome.title')" />
    <div
        class="flex min-h-dvh flex-col bg-slate-50 text-slate-900 dark:bg-slate-950 dark:text-slate-100"
    >
        <header
            class="mx-auto flex w-full max-w-4xl items-center justify-between p-4"
        >
            <span class="text-xl font-bold text-teal-700">DokanPrint</span>
            <nav class="flex gap-2 text-sm">
                <Link
                    v-if="$page.props.auth.user"
                    :href="dashboard()"
                    class="rounded border px-4 py-1.5"
                    >{{ t('welcome.dashboard') }}</Link
                >
                <template v-else>
                    <Link :href="login()" class="rounded px-4 py-1.5">{{
                        t('welcome.login')
                    }}</Link>
                    <Link
                        :href="register()"
                        class="rounded bg-teal-700 px-4 py-1.5 text-white"
                        >{{ t('welcome.register') }}</Link
                    >
                </template>
            </nav>
        </header>
        <main
            class="mx-auto flex w-full max-w-4xl flex-1 flex-col justify-center gap-8 p-6"
        >
            <h1 class="text-3xl leading-snug font-semibold md:text-5xl">
                {{ t('welcome.tagline') }}
            </h1>
            <ul class="space-y-3 text-lg">
                <li v-for="p in points" :key="p" class="flex gap-3">
                    <span class="text-teal-700">✓</span>{{ p }}
                </li>
            </ul>
            <div>
                <Link
                    :href="$page.props.auth.user ? dashboard() : register()"
                    class="inline-block rounded-xl bg-teal-700 px-6 py-3 text-lg font-semibold text-white"
                >
                    {{
                        $page.props.auth.user
                            ? t('welcome.dashboard')
                            : t('welcome.register')
                    }}
                </Link>
            </div>
            <p class="flex flex-wrap gap-4 text-sm">
                <a
                    :href="directory.index().url"
                    class="text-teal-800 underline"
                    >{{ t('welcome.find_shop') }}</a
                >
                <Link :href="pricing()" class="text-teal-800 underline">{{
                    t('welcome.see_pricing')
                }}</Link>
            </p>
        </main>
    </div>
</template>
