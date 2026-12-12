<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { Globe, Menu, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import SiteFooter from '@/components/site/SiteFooter.vue';
import { dashboard, home, login, pricing, register } from '@/routes';
import directory from '@/routes/directory';
import site from '@/routes/site';
import type { SiteShared } from '@/types/site';

/** Header and footer of the public pages (home, features, pricing, FAQ, about, contact, legal). */
const page = usePage();
const shared = computed(() => page.props.site as SiteShared);
const user = computed(() => (page.props.auth as { user?: unknown }).user);
const open = ref(false);
const scrolled = ref(false);

const nav = computed(() => [
    { href: home().url, label: shared.value.nav.home },
    { href: site.features().url, label: shared.value.nav.features },
    { href: pricing().url, label: shared.value.nav.pricing },
    { href: directory.index().url, label: shared.value.nav.shops },
    { href: site.faq().url, label: shared.value.nav.faq },
    { href: site.contact().url, label: shared.value.nav.contact },
]);
// The shop directory is plain HTML (not Inertia), so it needs a full page load.
const isInertia = (href: string) => href !== directory.index().url;
const current = (href: string) => page.url.split('?')[0] === href;
const langHref = computed(() => {
    const [path, query = ''] = page.url.split('?');
    const params = new URLSearchParams(query);
    params.set('lang', shared.value.otherLocale);

    return `${path}?${params}`;
});

watch(
    () => page.url,
    () => (open.value = false),
);
if (typeof window !== 'undefined') {
    window.addEventListener(
        'scroll',
        () => (scrolled.value = window.scrollY > 8),
        { passive: true },
    );
}
</script>

<template>
    <div class="flex min-h-dvh flex-col bg-white text-slate-800">
        <header
            class="sticky top-0 z-40 border-b transition-colors"
            :class="
                scrolled || open
                    ? 'border-slate-200 bg-white/90 backdrop-blur-md'
                    : 'border-transparent bg-white/70 backdrop-blur-sm'
            "
        >
            <div
                class="relative mx-auto flex h-16 max-w-6xl items-center gap-6 px-4"
            >
                <Link
                    :href="home()"
                    class="flex shrink-0 items-center gap-2.5 text-lg font-bold tracking-tight text-slate-900"
                >
                    <img
                        src="/icons/icon-192.png"
                        alt=""
                        class="size-9 rounded-xl shadow-sm"
                    />
                    {{ $page.props.name }}
                </Link>

                <nav
                    class="hidden flex-1 items-center justify-center gap-1 lg:flex xl:absolute xl:left-1/2 xl:flex-none xl:-translate-x-1/2"
                >
                    <component
                        :is="isInertia(item.href) ? Link : 'a'"
                        v-for="item in nav"
                        :key="item.href"
                        :href="item.href"
                        class="rounded-lg px-3 py-2 text-[15px] transition-colors hover:bg-slate-100 hover:text-slate-900"
                        :class="
                            current(item.href)
                                ? 'font-semibold text-teal-700'
                                : 'text-slate-600'
                        "
                        >{{ item.label }}</component
                    >
                </nav>

                <div class="ml-auto hidden items-center gap-2 lg:flex">
                    <a
                        :href="langHref"
                        class="flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm text-slate-600 hover:bg-slate-100"
                        data-test="lang-switch"
                    >
                        <Globe class="size-4" />{{ shared.nav.language }}
                    </a>
                    <Link
                        v-if="user"
                        :href="dashboard()"
                        class="rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-medium text-white shadow-sm hover:bg-slate-800"
                        >{{ shared.nav.dashboard }}</Link
                    >
                    <template v-else>
                        <Link
                            :href="login()"
                            class="rounded-lg px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100"
                            >{{ shared.nav.login }}</Link
                        >
                        <Link
                            :href="register()"
                            class="rounded-xl bg-teal-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm shadow-teal-600/30 hover:bg-teal-700"
                            >{{ shared.nav.start }}</Link
                        >
                    </template>
                </div>

                <button
                    type="button"
                    class="ml-auto rounded-lg p-2 text-slate-700 hover:bg-slate-100 lg:hidden"
                    :aria-label="shared.nav.menu"
                    :aria-expanded="open"
                    data-test="mobile-menu"
                    @click="open = !open"
                >
                    <X v-if="open" class="size-6" />
                    <Menu v-else class="size-6" />
                </button>
            </div>

            <!-- Phone menu -->
            <div
                v-if="open"
                class="border-t border-slate-100 bg-white px-4 pt-2 pb-5 shadow-lg lg:hidden"
            >
                <component
                    :is="isInertia(item.href) ? Link : 'a'"
                    v-for="item in nav"
                    :key="item.href"
                    :href="item.href"
                    class="block rounded-lg px-3 py-3 text-base font-medium text-slate-700 hover:bg-slate-50"
                    >{{ item.label }}</component
                >
                <a
                    :href="langHref"
                    class="flex items-center gap-2 rounded-lg px-3 py-3 text-base text-slate-600 hover:bg-slate-50"
                >
                    <Globe class="size-4" />{{ shared.nav.language }}
                </a>
                <div class="mt-3 grid gap-2">
                    <Link
                        v-if="user"
                        :href="dashboard()"
                        class="rounded-xl bg-slate-900 px-4 py-3 text-center font-medium text-white"
                        >{{ shared.nav.dashboard }}</Link
                    >
                    <template v-else>
                        <Link
                            :href="register()"
                            class="rounded-xl bg-teal-600 px-4 py-3 text-center font-semibold text-white"
                            >{{ shared.nav.start }}</Link
                        >
                        <Link
                            :href="login()"
                            class="rounded-xl border border-slate-200 px-4 py-3 text-center font-medium"
                            >{{ shared.nav.login }}</Link
                        >
                    </template>
                </div>
            </div>
        </header>

        <main class="flex-1">
            <slot />
        </main>

        <SiteFooter :site="shared" />
    </div>
</template>
