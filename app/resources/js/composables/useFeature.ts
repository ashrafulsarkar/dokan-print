import { usePage } from '@inertiajs/vue3';
import type { BillingSummaryProp } from '@/types/dokan';

/**
 * Is a plan feature on for the current shop (§10)? Locked buttons are hidden; the server
 * refuses the action anyway (RequireFeature middleware).
 */
export function useFeature() {
    const page = usePage();

    return (feature: string): boolean => {
        const billing = page.props.billing as
            | BillingSummaryProp
            | null
            | undefined;

        return billing?.features?.[feature] !== false;
    };
}
