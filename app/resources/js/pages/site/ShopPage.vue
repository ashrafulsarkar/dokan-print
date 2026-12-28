<script setup lang="ts">
import { Clock, MapPin, Phone } from '@lucide/vue';
import { computed } from 'vue';
import Breadcrumbs from '@/components/site/Breadcrumbs.vue';
import DirectoryPage from '@/components/site/DirectoryPage.vue';
import ShopCard from '@/components/site/ShopCard.vue';
import SiteHead from '@/components/site/SiteHead.vue';
import type { Crumb, DirectoryShop } from '@/types/site';

/** One listed shop's public page (§5.6). */
const props = defineProps<{
    content: Record<string, string>;
    crumbs: Crumb[];
    shop: DirectoryShop;
}>();

const details = computed(() =>
    [
        { key: 'address', icon: MapPin, text: props.shop.address, href: null },
        {
            key: 'phone',
            icon: Phone,
            text: props.shop.phone,
            href: `tel:${props.shop.phone}`,
        },
        { key: 'hours', icon: Clock, text: props.shop.hours, href: null },
    ].filter((d) => d.text),
);
</script>

<template>
    <SiteHead />
    <DirectoryPage>
        <Breadcrumbs :crumbs="crumbs" />
        <div class="max-w-xl space-y-4">
            <ShopCard :shop="shop" :words="content" heading="h1" />
            <dl
                v-if="details.length"
                class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 text-sm shadow-sm"
            >
                <div v-for="d in details" :key="d.key" class="flex gap-3">
                    <component
                        :is="d.icon"
                        class="mt-0.5 size-5 shrink-0 text-teal-600"
                        aria-hidden="true"
                    />
                    <div class="min-w-0">
                        <dt class="text-slate-500">{{ content[d.key] }}</dt>
                        <dd class="break-words text-slate-900">
                            <a v-if="d.href" :href="d.href" class="underline">{{
                                d.text
                            }}</a>
                            <template v-else>{{ d.text }}</template>
                        </dd>
                    </div>
                </div>
            </dl>
            <p class="text-sm leading-relaxed text-slate-600">
                {{ content.how }}
            </p>
        </div>
    </DirectoryPage>
</template>
