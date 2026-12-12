<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    FileText,
    MessageCircle,
    BadgePercent,
    BookOpen,
    CreditCard,
    Gift,
    Settings,
    Shield,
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
} from '@lucide/vue';
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { usePage } from '@inertiajs/vue3';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import { useFeature } from '@/composables/useFeature';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { billing, dashboard } from '@/routes';
import admin from '@/routes/admin';
import dashboardRoutes from '@/routes/dashboard';
import shopRoutes from '@/routes/shop';
import type { CurrentShopProp } from '@/types/dokan';
import type { NavItem } from '@/types';

const { t } = useI18n();
const page = usePage();
const can = useFeature();
const shop = computed(() => page.props.shop as CurrentShopProp | null);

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
                  title: t('nav.devices'),
                  href: shopRoutes.devices(),
                  icon: Printer,
              },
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
              {
                  title: t('nav.channels'),
                  href: shopRoutes.channels(),
                  icon: MessageCircle,
              },
          ]
        : []),
    { title: t('nav.cv'), href: dashboardRoutes.cv(), icon: FileText },
    { title: t('nav.poster'), href: shopRoutes.poster(), icon: QrCode },
    { title: t('nav.billing'), href: billing(), icon: CreditCard },
]);

const mainNavItems = computed<NavItem[]>(() =>
    onAdmin.value
        ? [
              ...adminNavItems.value,
              { title: t('admin.nav.back'), href: dashboard(), icon: Store },
          ]
        : [
              ...shopNavItems.value,
              ...(isAdmin.value
                  ? [
                        {
                            title: t('nav.admin'),
                            href: admin.dashboard(),
                            icon: Shield,
                        },
                    ]
                  : []),
          ],
);

const footerNavItems = computed<NavItem[]>(() =>
    shop.value && !onAdmin.value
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
                        <Link :href="dashboard()">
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
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
