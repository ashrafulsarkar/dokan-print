<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue';
import Counter from './views/Counter.vue';
import Settings from './views/Settings.vue';

// Two windows, one bundle: the counter window opens index.html#/counter.
const route = ref(location.hash);
const sync = () => (route.value = location.hash);
onMounted(() => window.addEventListener('hashchange', sync));
onUnmounted(() => window.removeEventListener('hashchange', sync));
</script>

<template>
    <Counter v-if="route === '#/counter'" />
    <Settings v-else />
</template>
