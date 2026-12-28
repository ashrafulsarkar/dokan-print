<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import type { SiteShared } from '@/types/site';

/** Title, description and canonical of a public page. The server sends the same ones in
    app.blade.php; the head-keys let Inertia replace those instead of adding a second set. */
const page = usePage<{ site: SiteShared }>();
</script>

<template>
    <Head :title="page.props.site.meta.title">
        <meta
            head-key="description"
            name="description"
            :content="page.props.site.meta.description"
        />
        <link
            head-key="canonical"
            rel="canonical"
            :href="page.props.site.meta.canonical"
        />
        <meta
            v-if="page.props.site.meta.noindex"
            head-key="robots"
            name="robots"
            content="noindex"
        />
    </Head>
</template>
