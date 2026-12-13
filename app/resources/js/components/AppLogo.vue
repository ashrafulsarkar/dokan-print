<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';

const name = usePage().props.name;
</script>

<template>
    <!-- The app icon, as on the public site header and the favicon. -->
    <img
        src="/icons/icon-192.png"
        alt=""
        class="aspect-square size-8 shrink-0 rounded-lg shadow-sm"
    />
    <div class="ml-1 grid flex-1 text-left text-sm">
        <span class="mb-0.5 truncate leading-tight font-semibold">{{
            name
        }}</span>
    </div>
</template>
