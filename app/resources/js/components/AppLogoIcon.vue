<script setup lang="ts">
/** The DokanPrint mark (the same icon as the PWA and the public site). */
defineOptions({
    inheritAttrs: false,
});
</script>

<template>
    <img
        src="/icons/icon-192.png"
        alt=""
        class="rounded-[22%] object-contain"
        v-bind="$attrs"
    />
</template>
