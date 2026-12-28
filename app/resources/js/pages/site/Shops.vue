<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { LocateFixed, Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import DirectoryPage from '@/components/site/DirectoryPage.vue';
import PlaceLinks from '@/components/site/PlaceLinks.vue';
import SelectBox from '@/components/site/SelectBox.vue';
import ShopList from '@/components/site/ShopList.vue';
import SiteHead from '@/components/site/SiteHead.vue';
import directory from '@/routes/directory';
import type { DirectoryArea, DirectoryShop } from '@/types/site';

/** "কাছের দোকান খুঁজুন" (§5.6): by district or by the customer's position. */
const props = defineProps<{
    content: Record<string, string>;
    districts: { slug: string; name: string }[];
    areas: DirectoryArea[];
    district: string | null;
    upazila: string | null;
    shops: DirectoryShop[] | null;
    countText: string | null;
    none: string;
}>();

const district = ref('');
const upazila = ref('');
// Also after the browser's back button, which brings other props to the same page.
watch(
    () => [props.district, props.upazila],
    () => {
        district.value = props.district ?? '';
        upazila.value = props.upazila ?? '';
    },
    { immediate: true },
);
// Only upazilas that have a listed shop.
const upazilas = computed(
    () => props.areas.find((a) => a.slug === district.value)?.upazilas ?? [],
);

const searching = ref(false);
const status = ref('');
const search = (query: Record<string, string>) =>
    router.get(directory.index().url, query, {
        preserveState: true,
        preserveScroll: true,
        onStart: () => (searching.value = true),
        onFinish: () => {
            searching.value = false;
            status.value = '';
        },
    });

function byDistrict() {
    search({
        ...(district.value && { district: district.value }),
        ...(upazila.value && { upazila: upazila.value }),
    });
}

/** The position goes only into this search's URL; it is not stored. */
function nearMe() {
    if (!navigator.geolocation) {
        status.value = props.content.location_denied;

        return;
    }

    status.value = props.content.locating;
    navigator.geolocation.getCurrentPosition(
        ({ coords }) =>
            search({
                lat: coords.latitude.toFixed(4),
                lng: coords.longitude.toFixed(4),
            }),
        () => (status.value = props.content.location_denied),
        { timeout: 10000, maximumAge: 600000 },
    );
}
</script>

<template>
    <SiteHead />

    <DirectoryPage>
        <header class="text-center">
            <h1
                class="text-3xl leading-tight font-bold text-slate-900 sm:text-4xl"
            >
                {{ content.title }}
            </h1>
            <p class="mt-3 text-slate-600 sm:text-lg">{{ content.intro }}</p>
            <button
                type="button"
                class="mt-6 inline-flex h-12 items-center gap-2 rounded-xl bg-teal-700 px-6 font-semibold text-white shadow-sm hover:bg-teal-800 disabled:opacity-60"
                :disabled="searching"
                data-test="near-me"
                @click="nearMe"
            >
                <LocateFixed class="size-5" />{{ content.near_me }}
            </button>
            <p class="mt-3 text-sm text-slate-500" aria-live="polite">
                {{ status || content.location_note }}
            </p>
        </header>

        <form
            class="grid gap-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-[1fr_1fr_auto] sm:items-end sm:p-5"
            @submit.prevent="byDistrict"
        >
            <label class="grid gap-1.5 text-sm font-medium text-slate-700"
                >{{ content.district }}
                <SelectBox
                    v-model="district"
                    data-test="district"
                    @change="upazila = ''"
                >
                    <option value="">{{ content.any }}</option>
                    <option
                        v-for="d in districts"
                        :key="d.slug"
                        :value="d.slug"
                    >
                        {{ d.name }}
                    </option>
                </SelectBox>
            </label>
            <label class="grid gap-1.5 text-sm font-medium text-slate-700"
                >{{ content.upazila }}
                <SelectBox v-model="upazila" data-test="upazila">
                    <option value="">{{ content.any }}</option>
                    <option v-for="u in upazilas" :key="u.slug" :value="u.slug">
                        {{ u.name }}
                    </option>
                </SelectBox>
            </label>
            <button
                type="submit"
                class="inline-flex h-12 items-center justify-center gap-2 rounded-xl bg-slate-900 px-6 font-medium text-white hover:bg-slate-800 disabled:opacity-60"
                :disabled="searching"
                data-test="search"
            >
                <Search class="size-4" />{{ content.search }}
            </button>
        </form>

        <ShopList
            v-if="shops"
            :shops="shops"
            :count-text="countText ?? ''"
            :none="none"
            :words="content"
        />

        <section v-if="areas.length" class="space-y-4">
            <h2 class="text-lg font-semibold text-slate-900">
                {{ content.all_districts }}
            </h2>
            <PlaceLinks :places="areas" />
        </section>
    </DirectoryPage>
</template>
