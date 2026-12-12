import { createInertiaApp, router } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import { i18n, loadTranslations } from '@/i18n';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import SiteLayout from '@/layouts/SiteLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { initializeFlashToast } from '@/lib/flashToast';
import { initializePwa } from '@/lib/pwa';

const appName = import.meta.env.VITE_APP_NAME || 'DokanPrint';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'Pricing':
            case name.startsWith('site/'):
                return SiteLayout;
            case name.startsWith('customer/'):
                return null;
            case name.startsWith('auth/'):
            case name === 'shop/Onboarding':
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    withApp: (app, { page }) => {
        loadTranslations((page.props as { translations?: never }).translations);
        app.use(i18n);
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        color: '#0f766e',
    },
});

router.on('navigate', (event) => {
    loadTranslations(
        (event.detail.page.props as { translations?: never }).translations,
    );
});

initializeTheme();
initializeFlashToast();
initializePwa();
