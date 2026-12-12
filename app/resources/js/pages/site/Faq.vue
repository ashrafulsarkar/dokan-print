<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { MessageCircle } from '@lucide/vue';
import { computed } from 'vue';
import FaqList from '@/components/site/FaqList.vue';
import PageHero from '@/components/site/PageHero.vue';
import siteRoutes from '@/routes/site';
import type { FaqGroup, SiteShared } from '@/types/site';

const props = defineProps<{
    content: {
        title: string;
        description: string;
        lead: string;
        still: string;
        still_body: string;
        groups: FaqGroup[];
    };
    site: SiteShared;
}>();

// FAQPage structured data for search engines.
const jsonLd = computed(() =>
    JSON.stringify({
        '@context': 'https://schema.org',
        '@type': 'FAQPage',
        mainEntity: props.content.groups.flatMap((g) =>
            g.items.map((i) => ({
                '@type': 'Question',
                name: i.q,
                acceptedAnswer: { '@type': 'Answer', text: i.a },
            })),
        ),
    }),
);
</script>

<template>
    <Head :title="content.title">
        <meta name="description" :content="content.description" />
        <component :is="'script'" type="application/ld+json">{{
            jsonLd
        }}</component>
    </Head>

    <PageHero :title="content.title" :lead="content.lead" />

    <div
        class="mx-auto grid max-w-6xl gap-10 px-4 py-14 lg:grid-cols-[14rem_1fr]"
    >
        <nav class="hidden lg:block" aria-label="FAQ">
            <ul class="sticky top-24 space-y-1 text-sm">
                <li v-for="(g, i) in content.groups" :key="g.title">
                    <a
                        :href="`#faq-${i}`"
                        class="block rounded-lg px-3 py-2 text-slate-600 hover:bg-slate-100 hover:text-slate-900"
                        >{{ g.title }}</a
                    >
                </li>
            </ul>
        </nav>
        <div class="space-y-12">
            <section
                v-for="(g, i) in content.groups"
                :id="`faq-${i}`"
                :key="g.title"
                class="scroll-mt-24"
            >
                <h2 class="mb-4 text-xl font-bold text-slate-900">
                    {{ g.title }}
                </h2>
                <FaqList :items="g.items" :name="`faq-${i}`" />
            </section>

            <div
                class="flex flex-col items-start gap-4 rounded-2xl bg-teal-50 p-6 sm:flex-row sm:items-center"
            >
                <span
                    class="grid size-12 shrink-0 place-items-center rounded-xl bg-teal-600 text-white"
                    ><MessageCircle class="size-6"
                /></span>
                <div class="flex-1">
                    <p class="font-semibold text-slate-900">
                        {{ content.still }}
                    </p>
                    <p class="text-slate-600">{{ content.still_body }}</p>
                </div>
                <Link
                    :href="siteRoutes.contact()"
                    class="rounded-xl bg-slate-900 px-5 py-3 font-semibold text-white hover:bg-slate-800"
                    >{{ site.nav.contact }}</Link
                >
            </div>
        </div>
    </div>
</template>
