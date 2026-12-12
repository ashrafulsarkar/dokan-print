<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { home, pricing } from '@/routes';
import directory from '@/routes/directory';
import siteRoutes from '@/routes/site';
import type { SiteShared } from '@/types/site';
import ContactList from './ContactList.vue';

const props = defineProps<{ site: SiteShared }>();

const columns = computed(() => [
    {
        title: props.site.footer.product,
        links: [
            { href: siteRoutes.features().url, label: props.site.nav.features },
            { href: pricing().url, label: props.site.nav.pricing },
            // The directory is plain HTML, not an Inertia page.
            {
                href: directory.index().url,
                label: props.site.nav.shops,
                plain: true,
            },
            { href: siteRoutes.faq().url, label: props.site.nav.faq },
        ],
    },
    {
        title: props.site.footer.company,
        links: (
            ['about', 'contact', 'privacy', 'terms', 'refund'] as const
        ).map((key) => ({
            href: siteRoutes[key]().url,
            label: props.site.nav[key],
        })),
    },
]);
</script>

<template>
    <footer class="bg-slate-950 text-slate-400">
        <div
            class="mx-auto grid max-w-6xl gap-10 px-4 py-14 sm:grid-cols-2 lg:grid-cols-[1.4fr_1fr_1fr_1.3fr]"
        >
            <div class="space-y-4">
                <Link
                    :href="home()"
                    class="flex items-center gap-2.5 text-lg font-bold text-white"
                >
                    <img
                        src="/icons/icon-192.png"
                        alt=""
                        class="size-9 rounded-xl"
                    />{{ $page.props.name }}
                </Link>
                <p class="max-w-xs text-sm leading-relaxed">
                    {{ site.footer.blurb }}
                </p>
            </div>
            <div v-for="col in columns" :key="col.title">
                <h2 class="mb-4 text-sm font-semibold text-white">
                    {{ col.title }}
                </h2>
                <ul class="space-y-2.5 text-sm">
                    <li v-for="link in col.links" :key="link.href">
                        <a
                            v-if="'plain' in link"
                            :href="link.href"
                            class="transition-colors hover:text-white"
                            >{{ link.label }}</a
                        >
                        <Link
                            v-else
                            :href="link.href"
                            class="transition-colors hover:text-white"
                            >{{ link.label }}</Link
                        >
                    </li>
                </ul>
            </div>
            <div>
                <h2 class="mb-4 text-sm font-semibold text-white">
                    {{ site.nav.contact }}
                </h2>
                <ContactList
                    v-if="Object.keys(site.contact).length"
                    :contact="site.contact"
                    :labels="site.contactLabels"
                    dark
                    data-test="footer-contact"
                />
                <p v-else class="text-sm">{{ site.contactNone }}</p>
            </div>
        </div>
        <div class="border-t border-white/10">
            <p
                class="mx-auto max-w-6xl px-4 py-5 text-center text-xs text-slate-500"
            >
                © {{ site.year }} {{ site.legalName }}.
                {{ site.footer.rights }}
            </p>
        </div>
    </footer>
</template>
