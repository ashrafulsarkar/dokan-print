<script setup lang="ts">
import {
    Clock,
    Mail,
    MapPin,
    MessageCircle,
    Phone,
    ThumbsUp,
} from '@lucide/vue';
import type { ContactItem, ContactKey } from '@/types/site';

defineProps<{
    contact: Partial<Record<ContactKey, ContactItem>>;
    labels: Record<ContactKey, string>;
    dark?: boolean;
}>();

const icons = {
    phone: Phone,
    whatsapp: MessageCircle,
    email: Mail,
    facebook: ThumbsUp,
    address: MapPin,
    hours: Clock,
};
const external = (href: string) => href.startsWith('https://');
</script>

<template>
    <ul class="space-y-3 text-sm">
        <li
            v-for="(item, key) in contact"
            :key="key"
            class="flex items-start gap-3"
        >
            <component
                :is="icons[key]"
                class="mt-0.5 size-4 shrink-0"
                :class="dark ? 'text-teal-400' : 'text-teal-600'"
            />
            <span class="min-w-0">
                <span class="sr-only">{{ labels[key] }}: </span>
                <a
                    v-if="item!.href"
                    :href="item!.href"
                    :target="external(item!.href) ? '_blank' : undefined"
                    :rel="external(item!.href) ? 'noopener' : undefined"
                    class="break-words transition-colors"
                    :class="dark ? 'hover:text-white' : 'hover:text-teal-700'"
                    >{{ item!.text }}</a
                >
                <span v-else class="break-words whitespace-pre-line">{{
                    item!.text
                }}</span>
            </span>
        </li>
    </ul>
</template>
