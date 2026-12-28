<script setup lang="ts">
import Breadcrumbs from '@/components/site/Breadcrumbs.vue';
import PageHero from '@/components/site/PageHero.vue';
import PlaceLinks from '@/components/site/PlaceLinks.vue';
import ShopList from '@/components/site/ShopList.vue';
import SiteHead from '@/components/site/SiteHead.vue';
import type {
    Crumb,
    DirectoryPlace,
    DirectoryShop,
    SiteShared,
} from '@/types/site';

/** The shops of one district or upazila (§5.6). */
defineProps<{
    content: Record<string, string>;
    site: SiteShared;
    crumbs: Crumb[];
    upazilas: DirectoryPlace[];
    shops: DirectoryShop[];
    countText: string;
    none: string;
}>();
</script>

<template>
    <SiteHead />
    <PageHero :title="site.meta.title" :lead="content.how" />
    <div class="mx-auto max-w-6xl space-y-8 px-4 py-10">
        <Breadcrumbs :crumbs="crumbs" />
        <PlaceLinks v-if="upazilas.length" :places="upazilas" />
        <ShopList
            :shops="shops"
            :count-text="countText"
            :none="none"
            :words="content"
        />
    </div>
</template>
