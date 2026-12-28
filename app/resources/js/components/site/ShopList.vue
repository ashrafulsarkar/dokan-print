<script setup lang="ts">
import type { DirectoryShop } from '@/types/site';
import ShopCard from './ShopCard.vue';

defineProps<{
    shops: DirectoryShop[];
    countText: string;
    none: string;
    words: Record<string, string>;
}>();
</script>

<template>
    <section class="space-y-4" data-test="shop-list">
        <h2 v-if="shops.length" class="text-lg font-semibold text-slate-900">
            {{ countText }}
        </h2>
        <p
            v-if="!shops.length"
            class="rounded-2xl border border-slate-200 bg-white p-8 text-center text-slate-500"
        >
            {{ none }}
        </p>
        <div v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <ShopCard
                v-for="shop in shops"
                :key="shop.slug"
                :shop="shop"
                :words="words"
            />
        </div>
    </section>
</template>
