import { computed, ref } from 'vue';

/** The browser's install prompt event (Chromium only; not in the DOM typings). */
type InstallPromptEvent = Event & {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
};

const deferred = ref<InstallPromptEvent | null>(null);
const standalone = ref(false);

/** True on an iPhone/iPad browser, where the app is added from the Share menu instead. */
export function isIos(ua = navigator.userAgent): boolean {
    return /iphone|ipad|ipod/i.test(ua) && !/crios|fxios/i.test(ua);
}

/** Registers the service worker and listens for the install prompt (Phase 5). */
export function initializePwa(): void {
    if (typeof window === 'undefined') {
        return;
    }

    standalone.value =
        window.matchMedia?.('(display-mode: standalone)').matches ||
        (navigator as Navigator & { standalone?: boolean }).standalone === true;

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferred.value = event as InstallPromptEvent;
    });
    window.addEventListener('appinstalled', () => {
        deferred.value = null;
        standalone.value = true;
    });

    if ('serviceWorker' in navigator) {
        void navigator.serviceWorker.register('/sw.js').catch(() => undefined);
    }
}

export function usePwa() {
    const canInstall = computed(() => !standalone.value && !!deferred.value);
    const showIosHint = computed(
        () => !standalone.value && !deferred.value && isIos(),
    );

    async function install(): Promise<boolean> {
        const event = deferred.value;
        if (!event) {
            return false;
        }
        await event.prompt();
        const { outcome } = await event.userChoice;
        deferred.value = null;

        return outcome === 'accepted';
    }

    return { canInstall, showIosHint, install };
}

/**
 * Shows a notification. Phones (and the installed app) only allow it through the
 * service worker; desktop browsers also accept the plain constructor.
 */
export async function notify(
    title: string,
    options: NotificationOptions,
): Promise<void> {
    try {
        const reg = await navigator.serviceWorker?.getRegistration();
        if (reg) {
            await reg.showNotification(title, options);

            return;
        }
        new Notification(title, options);
    } catch {
        // A blocked or unsupported notification is not worth breaking the board for.
    }
}
