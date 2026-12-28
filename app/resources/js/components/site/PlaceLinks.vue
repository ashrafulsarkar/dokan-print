<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { DirectoryPlace } from '@/types/site';

/** Districts or upazilas that have shops, with how many. */
defineProps<{ places: DirectoryPlace[] }>();
</script>

<template>
    <ul class="flex flex-wrap gap-2 text-sm">
        <li v-for="place in places" :key="place.slug">
            <Link
                :href="place.url"
                class="inline-block rounded-full border border-slate-200 bg-white px-3.5 py-1.5 text-slate-700 transition-colors hover:border-teal-300 hover:bg-teal-50"
                >{{ place.name }} ({{ place.count }})</Link
            >
        </li>
    </ul>
</template>
