<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { localDigits } from '@/i18n';
import PageHero from '@/components/site/PageHero.vue';
import siteRoutes from '@/routes/site';
import type { LegalSection, SiteShared } from '@/types/site';

/** Privacy policy, terms of service and refund policy share this page. */
defineProps<{
    page: 'privacy' | 'terms' | 'refund';
    content: {
        title: string;
        description: string;
        lead: string;
        sections: LegalSection[];
    };
    site: SiteShared;
}>();
</script>

<template>
    <Head :title="content.title">
        <meta name="description" :content="content.description" />
    </Head>

    <PageHero
        :title="content.title"
        :lead="content.lead"
        :note="site.legal.updated"
    >
        <div class="mt-6 flex flex-wrap gap-2">
            <Link
                v-for="key in ['privacy', 'terms', 'refund'] as const"
                :key="key"
                :href="siteRoutes[key]()"
                class="rounded-full border px-4 py-1.5 text-sm transition"
                :class="
                    key === page
                        ? 'border-teal-600 bg-teal-600 text-white'
                        : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300'
                "
                >{{ site.nav[key] }}</Link
            >
        </div>
    </PageHero>

    <div
        class="mx-auto grid max-w-6xl gap-10 px-4 py-14 lg:grid-cols-[15rem_1fr]"
    >
        <nav class="hidden lg:block" :aria-label="site.legal.contents">
            <div class="sticky top-24">
                <p
                    class="mb-3 px-3 text-xs font-semibold tracking-wider text-slate-400 uppercase"
                >
                    {{ site.legal.contents }}
                </p>
                <ol class="space-y-0.5 text-sm">
                    <li v-for="(s, i) in content.sections" :key="s.title">
                        <a
                            :href="`#s-${i + 1}`"
                            class="flex gap-2 rounded-lg px-3 py-1.5 text-slate-600 hover:bg-slate-100 hover:text-slate-900"
                            ><span class="text-slate-400">{{
                                localDigits(i + 1)
                            }}</span
                            >{{ s.title }}</a
                        >
                    </li>
                </ol>
            </div>
        </nav>

        <article class="max-w-3xl space-y-10">
            <section
                v-for="(s, i) in content.sections"
                :id="`s-${i + 1}`"
                :key="s.title"
                class="scroll-mt-24"
                data-test="legal-section"
            >
                <h2
                    class="flex items-baseline gap-3 text-xl font-bold text-slate-900"
                >
                    <span class="text-base font-semibold text-teal-600"
                        >{{ localDigits(i + 1) }}.</span
                    >
                    {{ s.title }}
                </h2>
                <div
                    class="mt-4 space-y-4 text-[16px] leading-[1.8] text-slate-700"
                >
                    <p v-for="p in s.paras" :key="p">{{ p }}</p>
                    <ul v-if="s.points" class="space-y-2.5">
                        <li
                            v-for="point in s.points"
                            :key="point"
                            class="flex gap-3"
                        >
                            <span
                                class="mt-3 size-1.5 shrink-0 rounded-full bg-teal-500"
                            />{{ point }}
                        </li>
                    </ul>
                    <p v-for="p in s.paras_after" :key="p">{{ p }}</p>
                </div>
            </section>

            <p class="rounded-2xl bg-slate-50 p-5 text-[15px] text-slate-600">
                {{ site.legal.questions }}
                <Link
                    :href="siteRoutes.contact()"
                    class="font-semibold text-teal-700 underline-offset-2 hover:underline"
                    >{{ site.nav.contact }}</Link
                >
            </p>
        </article>
    </div>
</template>
