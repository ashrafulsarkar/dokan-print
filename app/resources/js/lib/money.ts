import { localDigits } from '@/i18n';

/** Paisa → "৳১,২৩৪" (Bangla digits when the UI is in Bangla). */
export function taka(paisa: number): string {
    const amount = paisa / 100;
    const text = amount.toLocaleString('en-IN', {
        maximumFractionDigits: Number.isInteger(amount) ? 0 : 2,
    });

    return '৳' + localDigits(text);
}
