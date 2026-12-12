<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowRight,
    BookOpen,
    Camera,
    Check,
    CircleCheck,
    Crop,
    FileText,
    IdCard,
    MapPin,
    MessageCircle,
    Printer,
    QrCode,
    ScrollText,
    Smartphone,
    Sparkles,
    Upload,
    Usb,
    Users,
    Wallet,
    WandSparkles,
} from '@lucide/vue';
import CtaBand from '@/components/site/CtaBand.vue';
import FaqList from '@/components/site/FaqList.vue';
import SectionHeading from '@/components/site/SectionHeading.vue';
import { localDigits } from '@/i18n';
import { pricing, register } from '@/routes';
import directory from '@/routes/directory';
import siteRoutes from '@/routes/site';
import type { FaqItem, HomePlan, SiteShared, TitledText } from '@/types/site';

type Feature = TitledText & { icon: keyof typeof featureIcons };
type HomeContent = Record<string, string> & {
    mock_items: string[];
    problems: TitledText[];
    steps: TitledText[];
    features: Feature[];
    customers: string[];
};

defineProps<{
    content: HomeContent;
    site: SiteShared;
    plans: HomePlan[];
    faq: FaqItem[];
}>();

const featureIcons = {
    photo: Camera,
    doc: FileText,
    printer: Printer,
    card: IdCard,
    ledger: BookOpen,
    chat: MessageCircle,
    money: Wallet,
    map: MapPin,
    phone: Smartphone,
    cv: ScrollText,
};
const problemIcons = [Users, Usb, Crop];
const stepIcons = [QrCode, Upload, WandSparkles, Printer];
</script>

<template>
    <Head :title="content.title">
        <meta name="description" :content="content.description" />
    </Head>

    <!-- Hero -->
    <section class="relative overflow-hidden">
        <div
            class="pointer-events-none absolute inset-0 bg-gradient-to-b from-teal-50 via-white to-white"
            aria-hidden="true"
        />
        <div
            class="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_1px_1px,rgb(15_118_110/0.09)_1px,transparent_0)] [mask-image:radial-gradient(ellipse_at_top,black_30%,transparent_75%)] [background-size:26px_26px]"
            aria-hidden="true"
        />
        <div
            class="pointer-events-none absolute -top-40 left-1/2 h-[28rem] w-[56rem] -translate-x-1/2 rounded-full bg-teal-300/25 blur-3xl"
            aria-hidden="true"
        />

        <div
            class="relative mx-auto grid max-w-6xl items-center gap-14 px-4 pt-14 pb-20 lg:grid-cols-[1.1fr_1fr] lg:pt-20 lg:pb-28"
        >
            <div>
                <p
                    class="inline-flex items-center gap-2 rounded-full border border-teal-200 bg-white/80 px-3.5 py-1.5 text-sm font-medium text-teal-800 shadow-sm"
                >
                    <Sparkles class="size-4 text-teal-600" />
                    {{ content.badge }}
                </p>
                <h1
                    class="mt-6 text-4xl leading-[1.25] font-bold tracking-tight text-slate-900 sm:text-5xl lg:text-[3.1rem]"
                >
                    {{ content.hero_title }}
                </h1>
                <p class="mt-6 max-w-xl text-lg leading-relaxed text-slate-600">
                    {{ content.hero_lead }}
                </p>
                <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                    <Link
                        :href="register()"
                        class="inline-flex items-center justify-center gap-2 rounded-xl bg-teal-600 px-6 py-3.5 text-base font-semibold text-white shadow-lg shadow-teal-600/25 transition hover:-translate-y-0.5 hover:bg-teal-700"
                        data-test="hero-start"
                    >
                        {{ content.hero_start }}
                        <ArrowRight class="size-4" />
                    </Link>
                    <a
                        :href="directory.index().url"
                        class="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-6 py-3.5 text-base font-semibold text-slate-800 shadow-sm transition hover:border-slate-300 hover:bg-slate-50"
                    >
                        <MapPin class="size-4 text-teal-600" />
                        {{ content.hero_shops }}
                    </a>
                </div>
                <p class="mt-6 flex items-center gap-2 text-sm text-slate-500">
                    <CircleCheck class="size-4 shrink-0 text-teal-600" />
                    {{ content.hero_note }}
                </p>
            </div>

            <!-- Product mockup: the customer's phone and the shop's order card -->
            <div class="relative mx-auto w-full max-w-md" aria-hidden="true">
                <div
                    class="absolute -inset-6 rounded-[3rem] bg-gradient-to-tr from-teal-200/50 to-emerald-100/40 blur-2xl"
                />
                <div class="relative flex items-end justify-center gap-4">
                    <div
                        class="w-56 shrink-0 rounded-[2.4rem] border-[7px] border-slate-900 bg-white shadow-2xl shadow-slate-900/20 sm:w-60"
                    >
                        <div
                            class="mx-auto mt-2 h-1.5 w-14 rounded-full bg-slate-200"
                        />
                        <div class="space-y-3 p-4">
                            <div
                                class="rounded-xl bg-teal-600 px-3 py-2 text-xs font-semibold text-white"
                            >
                                {{ $page.props.name }}
                            </div>
                            <div class="rounded-2xl bg-teal-50 p-4 text-center">
                                <p class="text-xs text-teal-700">
                                    {{ content.mock_token }}
                                </p>
                                <p
                                    class="text-5xl font-bold tracking-tight text-teal-700"
                                >
                                    {{ localDigits(12) }}
                                </p>
                            </div>
                            <div class="space-y-2">
                                <div
                                    v-for="(item, i) in content.mock_items"
                                    :key="item"
                                    class="flex items-center gap-2 text-[11px] text-slate-600"
                                >
                                    <span
                                        class="grid size-5 place-items-center rounded-full bg-teal-600 text-white"
                                        ><Check class="size-3"
                                    /></span>
                                    <span class="truncate">{{ item }}</span>
                                    <span
                                        v-if="i === 0"
                                        class="ml-auto rounded bg-emerald-100 px-1.5 py-0.5 text-[10px] font-semibold text-emerald-700"
                                        >{{ content.mock_ready }}</span
                                    >
                                </div>
                            </div>
                        </div>
                    </div>

                    <div
                        class="mb-10 hidden w-48 rotate-2 rounded-2xl border border-slate-200 bg-white p-4 shadow-xl sm:block"
                    >
                        <div class="flex items-center gap-2">
                            <span
                                class="grid size-8 place-items-center rounded-lg bg-teal-50 text-sm font-bold text-teal-700"
                                >{{ localDigits(12) }}</span
                            >
                            <span class="h-2 w-16 rounded bg-slate-200" />
                        </div>
                        <div class="mt-3 grid grid-cols-3 gap-1.5">
                            <div
                                v-for="n in 3"
                                :key="n"
                                class="aspect-[3/4] rounded-md bg-gradient-to-b from-slate-200 to-slate-100 ring-1 ring-slate-200"
                            />
                        </div>
                        <div
                            class="mt-3 flex items-center justify-center gap-1.5 rounded-lg bg-teal-600 py-2 text-xs font-semibold text-white"
                        >
                            <Printer class="size-3.5" />
                            {{ content.mock_print }}
                        </div>
                    </div>
                </div>
                <div
                    class="absolute bottom-10 -left-4 hidden items-center gap-2 rounded-xl border border-slate-100 bg-white px-3 py-2 text-xs font-medium text-slate-700 shadow-lg sm:flex"
                >
                    <QrCode class="size-4 text-teal-600" /> QR
                </div>
            </div>
        </div>
    </section>

    <!-- Problems -->
    <section class="mx-auto max-w-6xl px-4 py-16 sm:py-20">
        <SectionHeading :title="content.problems_title" />
        <div class="mt-12 grid gap-5 md:grid-cols-3">
            <div
                v-for="(p, i) in content.problems"
                :key="p.title"
                class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm transition hover:shadow-md"
            >
                <span
                    class="grid size-11 place-items-center rounded-xl bg-rose-50 text-rose-600"
                >
                    <component :is="problemIcons[i]" class="size-5" />
                </span>
                <h3 class="mt-5 text-lg font-semibold text-slate-900">
                    {{ p.title }}
                </h3>
                <p class="mt-2 leading-relaxed text-slate-600">{{ p.body }}</p>
            </div>
        </div>
    </section>

    <!-- How it works -->
    <section class="border-y border-slate-100 bg-slate-50/70 py-16 sm:py-24">
        <div class="mx-auto max-w-6xl px-4">
            <SectionHeading
                :eyebrow="content.steps_title"
                :title="content.steps_lead"
            />
            <ol class="relative mt-14 grid gap-8 md:grid-cols-4">
                <div
                    class="absolute top-7 right-[12%] left-[12%] hidden h-px bg-gradient-to-r from-teal-200 via-teal-400 to-teal-200 md:block"
                    aria-hidden="true"
                />
                <li
                    v-for="(s, i) in content.steps"
                    :key="s.title"
                    class="relative text-center"
                >
                    <span
                        class="relative mx-auto grid size-14 place-items-center rounded-2xl bg-white text-teal-600 shadow-md ring-1 ring-slate-200"
                    >
                        <component :is="stepIcons[i]" class="size-6" />
                        <span
                            class="absolute -top-2 -right-2 grid size-6 place-items-center rounded-full bg-teal-600 text-xs font-bold text-white"
                            >{{ localDigits(i + 1) }}</span
                        >
                    </span>
                    <h3 class="mt-5 text-lg font-semibold text-slate-900">
                        {{ s.title }}
                    </h3>
                    <p class="mt-2 text-[15px] leading-relaxed text-slate-600">
                        {{ s.body }}
                    </p>
                </li>
            </ol>
        </div>
    </section>

    <!-- Features -->
    <section class="mx-auto max-w-6xl px-4 py-16 sm:py-24">
        <SectionHeading
            :title="content.features_title"
            :lead="content.features_lead"
        />
        <div class="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            <div
                v-for="f in content.features"
                :key="f.title"
                class="group rounded-2xl border border-slate-200 bg-white p-6 transition hover:-translate-y-0.5 hover:border-teal-200 hover:shadow-lg hover:shadow-teal-900/5"
            >
                <span
                    class="grid size-11 place-items-center rounded-xl bg-teal-50 text-teal-600 transition group-hover:bg-teal-600 group-hover:text-white"
                >
                    <component :is="featureIcons[f.icon]" class="size-5" />
                </span>
                <h3 class="mt-5 text-lg font-semibold text-slate-900">
                    {{ f.title }}
                </h3>
                <p class="mt-2 leading-relaxed text-slate-600">{{ f.body }}</p>
            </div>
        </div>
        <div class="mt-10 text-center">
            <Link
                :href="siteRoutes.features()"
                class="inline-flex items-center gap-2 font-semibold text-teal-700 hover:text-teal-800"
            >
                {{ content.features_more }} <ArrowRight class="size-4" />
            </Link>
        </div>
    </section>

    <!-- For customers -->
    <section class="px-4">
        <div
            class="mx-auto grid max-w-6xl items-center gap-10 overflow-hidden rounded-3xl bg-gradient-to-br from-teal-600 to-emerald-600 p-8 text-white sm:p-12 lg:grid-cols-2"
        >
            <div>
                <h2 class="text-3xl font-bold tracking-tight sm:text-4xl">
                    {{ content.customers_title }}
                </h2>
                <p class="mt-4 text-lg text-teal-50">
                    {{ content.customers_lead }}
                </p>
            </div>
            <ul class="space-y-3">
                <li
                    v-for="c in content.customers"
                    :key="c"
                    class="flex items-start gap-3 rounded-xl bg-white/10 px-4 py-3 ring-1 ring-white/15 backdrop-blur"
                >
                    <CircleCheck
                        class="mt-0.5 size-5 shrink-0 text-emerald-200"
                    />
                    <span>{{ c }}</span>
                </li>
            </ul>
        </div>
    </section>

    <!-- Plans -->
    <section v-if="plans.length" class="mx-auto max-w-6xl px-4 py-16 sm:py-24">
        <SectionHeading
            :title="content.plans_title"
            :lead="content.plans_lead"
        />
        <div
            class="mx-auto mt-12 grid max-w-5xl gap-5"
            :class="plans.length >= 3 ? 'md:grid-cols-3' : 'md:grid-cols-2'"
        >
            <div
                v-for="plan in plans"
                :key="plan.slug"
                class="relative flex flex-col rounded-2xl border bg-white p-7"
                :class="
                    plan.popular
                        ? 'border-teal-500 shadow-xl ring-1 shadow-teal-900/10 ring-teal-500'
                        : 'border-slate-200'
                "
                data-test="home-plan"
            >
                <span
                    v-if="plan.popular"
                    class="absolute -top-3 left-1/2 -translate-x-1/2 rounded-full bg-teal-600 px-3 py-1 text-xs font-semibold text-white"
                    >{{ content.popular }}</span
                >
                <h3 class="text-lg font-semibold text-slate-900">
                    {{ plan.name }}
                </h3>
                <p class="mt-3">
                    <span
                        class="text-4xl font-bold tracking-tight text-slate-900"
                        >{{ plan.price }}</span
                    ><span class="text-slate-500">{{ content.per_month }}</span>
                </p>
                <ul class="mt-6 flex-1 space-y-2.5 text-[15px] text-slate-600">
                    <li
                        v-for="line in [plan.orders, plan.devices].filter(
                            Boolean,
                        )"
                        :key="line!"
                        class="flex items-center gap-2"
                    >
                        <Check class="size-4 text-teal-600" />{{ line }}
                    </li>
                </ul>
            </div>
        </div>
        <div class="mt-10 text-center">
            <Link
                :href="pricing()"
                class="inline-flex items-center gap-2 font-semibold text-teal-700 hover:text-teal-800"
            >
                {{ content.plans_cta }} <ArrowRight class="size-4" />
            </Link>
        </div>
    </section>

    <!-- FAQ preview -->
    <section
        class="border-t border-slate-100 bg-slate-50/70 py-16 sm:py-24"
        :class="{ 'mt-16': !plans.length }"
    >
        <div class="mx-auto max-w-3xl px-4">
            <SectionHeading :title="content.faq_title" />
            <FaqList :items="faq" class="mt-10" />
            <div class="mt-8 text-center">
                <Link
                    :href="siteRoutes.faq()"
                    class="inline-flex items-center gap-2 font-semibold text-teal-700 hover:text-teal-800"
                >
                    {{ content.faq_more }} <ArrowRight class="size-4" />
                </Link>
            </div>
        </div>
    </section>

    <CtaBand :cta="site.cta" />
</template>
