import { createI18n } from 'vue-i18n';

/**
 * UI strings come from lang/{bn,en}/ui.php via the shared Inertia prop `translations`
 * (sent once per locale). No Bangla is hard-coded in components (§18-3).
 */
export const i18n = createI18n({
    legacy: false,
    locale: 'bn',
    fallbackLocale: 'en',
    missingWarn: false,
    fallbackWarn: false,
    messages: {},
});

export function loadTranslations(
    t: { locale: string; messages: Record<string, unknown> } | undefined,
) {
    if (!t) {
        return;
    }

    i18n.global.setLocaleMessage(t.locale, t.messages as never);
    i18n.global.locale.value = t.locale as never;
    document.documentElement.lang = t.locale;
}

/** Bangla digits for counters and token numbers when the locale is bn. */
export function localDigits(
    value: number | string,
    locale = i18n.global.locale.value,
): string {
    const s = String(value);

    return locale === 'bn'
        ? s.replace(/\d/g, (d) => '০১২৩৪৫৬৭৮৯'[Number(d)])
        : s;
}
