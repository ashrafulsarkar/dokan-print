<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    BadgePercent,
    BookOpen,
    Camera,
    Check,
    FileText,
    Globe,
    Images,
    IdCard,
    LayoutGrid,
    LayoutList,
    MapPin,
    MessageCircle,
    Monitor,
    Palette,
    Printer,
    Smartphone,
    Store,
    Tags,
    Users,
    Wallet,
    Wifi,
} from '@lucide/vue';
import CtaBand from '@/components/site/CtaBand.vue';
import PageHero from '@/components/site/PageHero.vue';
import SectionHeading from '@/components/site/SectionHeading.vue';
import { localDigits } from '@/i18n';
import type { FeatureSection, SiteShared, TitledText } from '@/types/site';

defineProps<{
    content: Record<string, string> & {
        customer_steps: string[];
        shop_steps: string[];
        sections: FeatureSection[];
        needs: TitledText[];
    };
    site: SiteShared;
}>();

const icons: Record<string, unknown> = {
    orders: LayoutList,
    photo: Camera,
    documents: FileText,
    agent: Printer,
    tools: IdCard,
    services: Tags,
    credit: BookOpen,
    saved: Images,
    team: Users,
    channels: MessageCircle,
    payments: Wallet,
    directory: MapPin,
    counters: LayoutGrid,
    branding: Palette,
    cv: FileText,
    app: Smartphone,
    billing: BadgePercent,
};
const needIcons = [Monitor, Printer, Wifi, Smartphone];
</script>

<template>
    <Head :title="content.title">
        <meta name="description" :content="content.description" />
    </Head>

    <PageHero :title="content.title" :lead="content.lead" />

    <!-- How it works, two sides -->
    <section class="mx-auto max-w-6xl px-4 py-16 sm:py-20">
        <SectionHeading :title="content.how_title" />
        <div class="mt-12 grid gap-6 lg:grid-cols-2">
            <div
                v-for="side in [
                    {
                        title: content.how_customer,
                        steps: content.customer_steps,
                        icon: Smartphone,
                    },
                    {
                        title: content.how_shop,
                        steps: content.shop_steps,
                        icon: Store,
                    },
                ]"
                :key="side.title"
                class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8"
            >
                <h3
                    class="flex items-center gap-3 text-xl font-bold text-slate-900"
                >
                    <span
                        class="grid size-10 place-items-center rounded-xl bg-teal-600 text-white"
                        ><component :is="side.icon" class="size-5"
                    /></span>
                    {{ side.title }}
                </h3>
                <ol class="relative mt-8 space-y-6">
                    <div
                        class="absolute top-2 bottom-2 left-[15px] w-px bg-slate-200"
                        aria-hidden="true"
                    />
                    <li
                        v-for="(step, i) in side.steps"
                        :key="i"
                        class="relative flex gap-4"
                    >
                        <span
                            class="relative grid size-8 shrink-0 place-items-center rounded-full bg-teal-50 text-sm font-bold text-teal-700 ring-4 ring-white"
                            >{{ localDigits(i + 1) }}</span
                        >
                        <p class="pt-1 leading-relaxed text-slate-700">
                            {{ step }}
                        </p>
                    </li>
                </ol>
            </div>
        </div>
    </section>

    <!-- All features, with a sticky index on desktop -->
    <section class="border-t border-slate-100 bg-slate-50/70 py-16 sm:py-20">
        <div class="mx-auto max-w-6xl px-4">
            <SectionHeading
                :title="content.sections_title"
                :lead="content.plan_note"
            />
            <div class="mt-12 grid gap-10 lg:grid-cols-[15rem_1fr]">
                <nav class="hidden lg:block" :aria-label="content.toc">
                    <div class="sticky top-24">
                        <p
                            class="mb-3 px-3 text-xs font-semibold tracking-wider text-slate-400 uppercase"
                        >
                            {{ content.toc }}
                        </p>
                        <ul class="space-y-0.5 text-sm">
                            <li v-for="s in content.sections" :key="s.id">
                                <a
                                    :href="`#${s.id}`"
                                    class="block rounded-lg px-3 py-1.5 text-slate-600 hover:bg-white hover:text-teal-700"
                                    >{{ s.title }}</a
                                >
                            </li>
                        </ul>
                    </div>
                </nav>
                <div class="grid gap-5 md:grid-cols-2">
                    <article
                        v-for="s in content.sections"
                        :id="s.id"
                        :key="s.id"
                        class="scroll-mt-24 rounded-2xl border border-slate-200 bg-white p-6 transition hover:shadow-md"
                        data-test="feature-section"
                    >
                        <span
                            class="grid size-11 place-items-center rounded-xl bg-teal-50 text-teal-600"
                        >
                            <component
                                :is="icons[s.id] ?? Globe"
                                class="size-5"
                            />
                        </span>
                        <h3 class="mt-4 text-lg font-semibold text-slate-900">
                            {{ s.title }}
                        </h3>
                        <p class="mt-2 leading-relaxed text-slate-600">
                            {{ s.body }}
                        </p>
                        <ul class="mt-4 space-y-2">
                            <li
                                v-for="point in s.points"
                                :key="point"
                                class="flex gap-2.5 text-[15px] text-slate-700"
                            >
                                <Check
                                    class="mt-1 size-4 shrink-0 text-teal-600"
                                />{{ point }}
                            </li>
                        </ul>
                    </article>
                </div>
            </div>
        </div>
    </section>

    <!-- What you need -->
    <section class="mx-auto max-w-6xl px-4 py-16 sm:py-20">
        <SectionHeading :title="content.needs_title" />
        <div class="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            <div
                v-for="(n, i) in content.needs"
                :key="n.title"
                class="rounded-2xl border border-slate-200 p-6 text-center"
            >
                <span
                    class="mx-auto grid size-12 place-items-center rounded-2xl bg-slate-900 text-white"
                >
                    <component :is="needIcons[i]" class="size-5" />
                </span>
                <h3 class="mt-4 font-semibold text-slate-900">{{ n.title }}</h3>
                <p class="mt-2 text-[15px] leading-relaxed text-slate-600">
                    {{ n.body }}
                </p>
            </div>
        </div>
    </section>

    <CtaBand :cta="site.cta" />
</template>
