<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    ArrowUpRight,
    Clock,
    Info,
    Lightbulb,
    Mail,
    MapPin,
    MessageCircle,
    Phone,
    ThumbsUp,
} from '@lucide/vue';
import { computed } from 'vue';
import PageHero from '@/components/site/PageHero.vue';
import type { ContactKey, SiteShared } from '@/types/site';

const props = defineProps<{
    content: Record<string, string> & {
        actions: Partial<Record<ContactKey, string>>;
        tips: string[];
    };
    site: SiteShared;
}>();

const icons = {
    phone: Phone,
    whatsapp: MessageCircle,
    email: Mail,
    facebook: ThumbsUp,
    address: MapPin,
    hours: Clock,
};
// Ways to reach us first (phone, WhatsApp, email, Facebook), then address and hours.
const channels = computed(() =>
    (['phone', 'whatsapp', 'email', 'facebook'] as const).filter(
        (k) => props.site.contact[k],
    ),
);
const info = computed(() =>
    (['address', 'hours'] as const).filter((k) => props.site.contact[k]),
);
const external = (href: string) => href.startsWith('https://');
</script>

<template>
    <Head :title="content.title">
        <meta name="description" :content="content.description" />
    </Head>

    <PageHero :title="content.title" :lead="content.lead" />

    <section class="mx-auto max-w-6xl px-4 py-14 sm:py-20">
        <div class="grid gap-10 lg:grid-cols-[1fr_22rem]">
            <div class="space-y-6">
                <div
                    v-if="channels.length"
                    class="grid gap-4 sm:grid-cols-2"
                    data-test="contact-channels"
                >
                    <a
                        v-for="key in channels"
                        :key="key"
                        :href="site.contact[key]!.href!"
                        :target="
                            external(site.contact[key]!.href!)
                                ? '_blank'
                                : undefined
                        "
                        :rel="
                            external(site.contact[key]!.href!)
                                ? 'noopener'
                                : undefined
                        "
                        class="group flex flex-col rounded-2xl border border-slate-200 bg-white p-6 transition hover:-translate-y-0.5 hover:border-teal-200 hover:shadow-lg hover:shadow-teal-900/5"
                    >
                        <span
                            class="grid size-12 place-items-center rounded-xl bg-teal-50 text-teal-600 transition group-hover:bg-teal-600 group-hover:text-white"
                        >
                            <component :is="icons[key]" class="size-5" />
                        </span>
                        <span class="mt-5 text-sm text-slate-500">{{
                            site.contactLabels[key]
                        }}</span>
                        <span
                            class="mt-1 text-lg font-semibold break-words text-slate-900"
                            >{{ site.contact[key]!.text }}</span
                        >
                        <span
                            class="mt-4 inline-flex items-center gap-1 text-sm font-semibold text-teal-700"
                            >{{ content.actions[key] }}
                            <ArrowUpRight class="size-4"
                        /></span>
                    </a>
                </div>

                <div v-if="info.length" class="grid gap-4 sm:grid-cols-2">
                    <div
                        v-for="key in info"
                        :key="key"
                        class="flex gap-4 rounded-2xl bg-slate-50 p-6"
                    >
                        <component
                            :is="icons[key]"
                            class="mt-0.5 size-5 shrink-0 text-teal-600"
                        />
                        <div>
                            <p class="text-sm text-slate-500">
                                {{ site.contactLabels[key] }}
                            </p>
                            <p
                                class="mt-1 font-medium whitespace-pre-line text-slate-900"
                            >
                                {{ site.contact[key]!.text }}
                            </p>
                        </div>
                    </div>
                </div>

                <p
                    v-if="!channels.length && !info.length"
                    class="rounded-2xl border border-dashed border-slate-300 p-8 text-center text-slate-500"
                    data-test="contact-none"
                >
                    {{ site.contactNone }}
                </p>
            </div>

            <aside class="space-y-5">
                <div class="rounded-2xl border border-slate-200 p-6">
                    <h2
                        class="flex items-center gap-2 font-semibold text-slate-900"
                    >
                        <Lightbulb class="size-5 text-amber-500" />
                        {{ content.tips_title }}
                    </h2>
                    <ul class="mt-4 space-y-3 text-[15px] text-slate-600">
                        <li
                            v-for="tip in content.tips"
                            :key="tip"
                            class="flex gap-2.5"
                        >
                            <span
                                class="mt-2 size-1.5 shrink-0 rounded-full bg-teal-500"
                            />{{ tip }}
                        </li>
                    </ul>
                </div>
                <div class="rounded-2xl bg-teal-50 p-6">
                    <h2
                        class="flex items-center gap-2 font-semibold text-slate-900"
                    >
                        <Info class="size-5 text-teal-600" />
                        {{ content.customer_title }}
                    </h2>
                    <p class="mt-3 text-[15px] leading-relaxed text-slate-600">
                        {{ content.customer_body }}
                    </p>
                </div>
            </aside>
        </div>
    </section>
</template>
