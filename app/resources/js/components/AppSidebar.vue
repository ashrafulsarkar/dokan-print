<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    BookOpen,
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
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import dashboardRoutes from '@/routes/dashboard';
import shopRoutes from '@/routes/shop';
import type { CurrentShopProp } from '@/types/dokan';
import type { NavItem } from '@/types';

const { t } = useI18n();
const page = usePage();
const shop = computed(() => page.props.shop as CurrentShopProp | null);

const mainNavItems = computed<NavItem[]>(() => [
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
              {
                  title: t('nav.services'),
                  href: shopRoutes.services(),
                  icon: Wrench,
              },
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
          ]
        : []),
    { title: t('nav.poster'), href: shopRoutes.poster(), icon: QrCode },
]);

const footerNavItems = computed<NavItem[]>(() =>
    shop.value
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
