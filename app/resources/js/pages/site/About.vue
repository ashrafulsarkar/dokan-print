<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Coins, Languages, ShieldCheck, Smile } from '@lucide/vue';
import CtaBand from '@/components/site/CtaBand.vue';
import PageHero from '@/components/site/PageHero.vue';
import SectionHeading from '@/components/site/SectionHeading.vue';
import { localDigits } from '@/i18n';
import type { SiteShared, TitledText } from '@/types/site';

defineProps<{
    content: Record<string, string> & {
        sections: TitledText[];
        values: TitledText[];
    };
    site: SiteShared;
}>();
const valueIcons = [Smile, Languages, ShieldCheck, Coins];
</script>

<template>
    <Head :title="content.title">
        <meta name="description" :content="content.description" />
    </Head>

    <PageHero :title="content.title" :lead="content.lead" />

    <section class="mx-auto max-w-4xl px-4 py-16 sm:py-20">
        <div class="space-y-12">
            <div
                v-for="(s, i) in content.sections"
                :key="s.title"
                class="grid gap-4 sm:grid-cols-[4rem_1fr]"
            >
                <span
                    class="text-5xl leading-none font-bold text-teal-100"
                    aria-hidden="true"
                    >{{ localDigits(String(i + 1).padStart(2, '0')) }}</span
                >
                <div>
                    <h2 class="text-2xl font-bold text-slate-900">
                        {{ s.title }}
                    </h2>
                    <p class="mt-3 text-lg leading-relaxed text-slate-600">
                        {{ s.body }}
                    </p>
                </div>
            </div>
        </div>
    </section>

    <section class="border-t border-slate-100 bg-slate-50/70 py-16 sm:py-20">
        <div class="mx-auto max-w-6xl px-4">
            <SectionHeading :title="content.values_title" />
            <div class="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                <div
                    v-for="(v, i) in content.values"
                    :key="v.title"
                    class="rounded-2xl border border-slate-200 bg-white p-6"
                >
                    <span
                        class="grid size-11 place-items-center rounded-xl bg-teal-50 text-teal-600"
                    >
                        <component :is="valueIcons[i]" class="size-5" />
                    </span>
                    <h3 class="mt-4 text-lg font-semibold text-slate-900">
                        {{ v.title }}
                    </h3>
                    <p class="mt-2 leading-relaxed text-slate-600">
                        {{ v.body }}
                    </p>
                </div>
            </div>
        </div>
    </section>

    <CtaBand :cta="site.cta" />
</template>
