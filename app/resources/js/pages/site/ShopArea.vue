<script setup lang="ts">
import Breadcrumbs from '@/components/site/Breadcrumbs.vue';
import DirectoryPage from '@/components/site/DirectoryPage.vue';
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
    <DirectoryPage>
        <Breadcrumbs :crumbs="crumbs" />
        <header>
            <h1 class="text-2xl font-bold text-slate-900 sm:text-3xl">
                {{ site.meta.title }}
            </h1>
            <p class="mt-2 text-slate-600">{{ content.how }}</p>
        </header>
        <PlaceLinks v-if="upazilas.length" :places="upazilas" />
        <ShopList
            :shops="shops"
            :count-text="countText"
            :none="none"
            :words="content"
        />
    </DirectoryPage>
</template>
