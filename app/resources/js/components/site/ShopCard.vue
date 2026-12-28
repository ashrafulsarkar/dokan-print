<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Navigation, Send } from '@lucide/vue';
import type { DirectoryShop } from '@/types/site';

/** One shop of the public directory (§5.6). On the shop's own page its name is the h1. */
withDefaults(
    defineProps<{
        shop: DirectoryShop;
        words: Record<string, string>;
        heading?: 'h1' | 'h3';
    }>(),
    { heading: 'h3' },
);
</script>

<template>
    <article
        class="flex flex-col gap-3 rounded-2xl border bg-white p-5 shadow-sm"
        :class="
            shop.featured ? 'border-2 border-amber-400' : 'border-slate-200'
        "
        data-test="shop-card"
        :data-slug="shop.slug"
    >
        <div class="flex items-start gap-3">
            <img
                v-if="shop.logo_url"
                :src="shop.logo_url"
                alt=""
                class="size-12 rounded-lg object-cover"
                loading="lazy"
            />
            <div class="min-w-0 flex-1">
                <h1
                    v-if="heading === 'h1'"
                    class="text-2xl font-bold break-words text-slate-900"
                >
                    {{ shop.name }}
                </h1>
                <h3 v-else class="font-semibold break-words text-slate-900">
                    <Link :href="shop.page_url" class="hover:underline">{{
                        shop.name
                    }}</Link>
                </h3>
                <p class="text-sm text-slate-600">{{ shop.area }}</p>
            </div>
            <span
                v-if="shop.featured"
                class="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-900"
                >{{ words.featured }}</span
            >
        </div>
        <p class="flex flex-wrap gap-2 text-xs">
            <span
                class="rounded-full px-2 py-0.5"
                :class="
                    shop.is_open
                        ? 'bg-teal-100 text-teal-900'
                        : 'bg-slate-200 text-slate-700'
                "
                >{{ shop.is_open ? words.open : words.closed }}</span
            >
            <span
                v-if="shop.distance_text"
                class="rounded-full bg-sky-100 px-2 py-0.5 text-sky-900"
                data-test="distance"
                >{{ shop.distance_text }}</span
            >
            <span
                v-for="service in shop.services"
                :key="service"
                class="rounded-full border border-slate-200 px-2 py-0.5"
                >{{ service }}</span
            >
        </p>
        <p v-if="shop.photo_text" class="text-sm">{{ shop.photo_text }}</p>
        <div class="mt-auto flex gap-2 pt-1">
            <Link
                :href="shop.upload_url"
                class="flex flex-1 items-center justify-center gap-2 rounded-xl bg-teal-600 py-2.5 text-sm font-semibold text-white hover:bg-teal-700"
                data-test="send-files"
            >
                <Send class="size-4" />{{ words.send }}
            </Link>
            <a
                v-if="shop.maps_url"
                :href="shop.maps_url"
                target="_blank"
                rel="noopener"
                class="flex items-center gap-1.5 rounded-xl border border-slate-200 px-3 py-2.5 text-sm hover:bg-slate-50"
            >
                <Navigation class="size-4" />{{ words.directions }}
            </a>
        </div>
    </article>
</template>
