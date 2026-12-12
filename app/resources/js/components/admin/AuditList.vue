<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { formatDate } from '@/lib/dates';
import type { AuditEntry } from '@/types/dokan';

/** Who changed what and when (audit_logs), newest first. */
defineProps<{ entries: AuditEntry[] }>();
const { t } = useI18n();

function changes(e: AuditEntry): string {
    const keys = new Set([
        ...Object.keys(e.before ?? {}),
        ...Object.keys(e.after ?? {}),
    ]);

    return [...keys]
        .slice(0, 6)
        .map((k) => {
            const was = e.before?.[k];
            const now = e.after?.[k];

            return was === undefined
                ? `${k}: ${JSON.stringify(now)}`
                : `${k}: ${JSON.stringify(was)} → ${JSON.stringify(now)}`;
        })
        .join(' · ');
}
</script>

<template>
    <ul class="divide-y rounded-lg border text-sm">
        <li v-for="e in entries" :key="e.id" class="space-y-0.5 p-2">
            <div class="flex flex-wrap justify-between gap-2">
                <span class="font-mono text-xs font-semibold">{{
                    e.action
                }}</span>
                <span class="text-xs text-slate-500">{{
                    t('admin.audit_by', {
                        name: e.user?.name ?? t('admin.system_user'),
                        date: formatDate(e.created_at, true),
                    })
                }}</span>
            </div>
            <p class="text-xs break-all text-slate-600">{{ changes(e) }}</p>
        </li>
        <li v-if="!entries.length" class="p-4 text-center text-slate-400">—</li>
    </ul>
</template>
