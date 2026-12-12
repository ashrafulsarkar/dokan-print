import { i18n } from '@/i18n';

/** "১২ ডিসেম্বর ২০২৬" / "12 Dec 2026" in the current UI language. */
export function formatDate(
    iso: string | null | undefined,
    withTime = false,
): string {
    if (!iso) {
        return '';
    }

    return new Date(iso).toLocaleString(
        i18n.global.locale.value === 'bn' ? 'bn-BD' : 'en-GB',
        withTime
            ? { dateStyle: 'medium', timeStyle: 'short' }
            : { dateStyle: 'medium' },
    );
}
