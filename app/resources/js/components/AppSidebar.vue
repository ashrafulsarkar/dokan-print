<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    FileText,
    MessageCircle,
    BadgePercent,
    ChartColumn,
    BookOpen,
    CreditCard,
    Gift,
    Settings,
    ServerCog,
    Wallet,
    ExternalLink,
    History,
    Images,
    LayoutGrid,
    Printer,
    QrCode,
    Store,
    Tags,
    Users,
    Wrench,
    Download,
    IdCard,
    LifeBuoy,
} from '@lucide/vue';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { usePage } from '@inertiajs/vue3';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { useFeature } from '@/composables/useFeature';
import { usePwa } from '@/lib/pwa';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { billing, dashboard, support } from '@/routes';
import admin from '@/routes/admin';
import dashboardRoutes from '@/routes/dashboard';
import shopRoutes from '@/routes/shop';
import type { CurrentShopProp } from '@/types/dokan';
import type { NavItem } from '@/types';

const { t } = useI18n();
const page = usePage();
const can = useFeature();
const shop = computed(() => page.props.shop as CurrentShopProp | null);
const { canInstall, showIosHint, install } = usePwa();
const channelsOn = computed(() =>
    Object.values(
        (page.props.channels as Record<string, boolean> | undefined) ?? {},
    ).some(Boolean),
);

const { isCurrentUrl } = useCurrentUrl();
const isOwner = computed(() => shop.value?.role === 'owner');

const isAdmin = computed(
    () =>
        (page.props.auth as { user?: { is_super_admin?: boolean } }).user
            ?.is_super_admin === true,
);
const onAdmin = computed(() => page.url.startsWith('/admin'));

const adminNavItems = computed<NavItem[]>(() => [
    {
        title: t('admin.nav.dashboard'),
        href: admin.dashboard(),
        icon: LayoutGrid,
    },
    { title: t('admin.nav.shops'), href: admin.shops(), icon: Store },
    { title: t('admin.nav.payments'), href: admin.payments(), icon: Wallet },
    { title: t('support.title'), href: admin.support(), icon: LifeBuoy },
    { title: t('admin.nav.plans'), href: admin.plans(), icon: Tags },
    {
        title: t('admin.nav.coupons'),
        href: admin.coupons(),
        icon: BadgePercent,
    },
    { title: t('admin.nav.referrals'), href: admin.referrals(), icon: Gift },
    { title: t('admin.nav.settings'), href: admin.settings(), icon: Settings },
    { title: t('admin.nav.system'), href: admin.system(), icon: ServerCog },
]);

const shopNavItems = computed<NavItem[]>(() => [
    { title: t('nav.orders'), href: dashboard(), icon: LayoutGrid },
    { title: t('nav.history'), href: dashboardRoutes.history(), icon: History },
    { title: t('nav.credit'), href: dashboardRoutes.credit(), icon: BookOpen },
    {
        title: t('nav.saved_photos'),
        href: dashboardRoutes.savedPhotos(),
        icon: Images,
    },
    ...(shop.value?.role === 'owner'
        ? [
              {
                  title: t('nav.reports'),
                  href: dashboardRoutes.reports(),
                  icon: ChartColumn,
              },
              {
                  title: t('nav.pricing'),
                  href: shopRoutes.pricing(),
                  icon: Tags,
              },
              {
                  title: t('nav.profile'),
                  href: shopRoutes.profile(),
                  icon: Store,
              },
              ...(can('manual_services')
                  ? [
                        {
                            title: t('nav.services'),
                            href: shopRoutes.services(),
                            icon: Wrench,
                        },
                    ]
                  : []),
              {
                  title: t('nav.staff'),
                  href: shopRoutes.staff(),
                  icon: Users,
              },
              {
                  title: t('nav.counters'),
                  href: shopRoutes.counters(),
                  icon: LayoutGrid,
              },
              {
                  title: t('nav.payments'),
                  href: shopRoutes.payments(),
                  icon: Wallet,
              },
              // Only once Telegram, WhatsApp or SMS is switched on.
              ...(channelsOn.value
                  ? [
                        {
                            title: t('nav.channels'),
                            href: shopRoutes.channels(),
                            icon: MessageCircle,
                        },
                    ]
                  : []),
          ]
        : []),
    ...(can('nid_tool')
        ? [
              {
                  title: t('card.nav'),
                  href: dashboardRoutes.cardCopy(),
                  icon: IdCard,
              },
          ]
        : []),
    { title: t('nav.cv'), href: dashboardRoutes.cv(), icon: FileText },
    { title: t('nav.poster'), href: shopRoutes.poster(), icon: QrCode },
    { title: t('nav.billing'), href: billing(), icon: CreditCard },
    { title: t('support.title'), href: support(), icon: LifeBuoy },
]);

// Super admins have no shop of their own: they only ever see the admin menu.
const mainNavItems = computed<NavItem[]>(() =>
    isAdmin.value || onAdmin.value ? adminNavItems.value : shopNavItems.value,
);
const homeHref = computed(() =>
    isAdmin.value ? admin.dashboard() : dashboard(),
);

const footerNavItems = computed<NavItem[]>(() =>
    shop.value && !onAdmin.value && !isAdmin.value
        ? [
              {
                  title: t('nav.open_page'),
                  href: shop.value.upload_url,
                  icon: ExternalLink,
              },
          ]
        : [],
);
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="homeHref">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <SidebarMenu v-if="shop && !onAdmin && canInstall">
                <SidebarMenuItem>
                    <SidebarMenuButton
                        data-test="install-app"
                        class="text-teal-700 dark:text-teal-300"
                        @click="install()"
                    >
                        <Download />
                        <span>{{ t('pwa.install') }}</span>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
            <p
                v-else-if="shop && !onAdmin && showIosHint"
                class="px-2 text-xs text-muted-foreground group-data-[collapsible=icon]:hidden"
            >
                {{ t('pwa.install_ios') }}
            </p>
            <!-- প্রিন্ট এজেন্ট sits under "install app": both are about setting up a device. -->
            <SidebarMenu v-if="isOwner && !onAdmin">
                <SidebarMenuItem>
                    <SidebarMenuButton
                        as-child
                        :is-active="isCurrentUrl(shopRoutes.devices())"
                        :tooltip="t('nav.devices')"
                    >
                        <Link :href="shopRoutes.devices()">
                            <Printer />
                            <span>{{ t('nav.devices') }}</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
