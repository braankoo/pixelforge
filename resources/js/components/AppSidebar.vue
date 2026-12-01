<script setup lang="ts">
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import type { SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { BarChart3, Images, Sparkles, Wallet } from 'lucide-vue-next';
import { computed } from 'vue';
import AppLogo from './AppLogo.vue';

const page = usePage<SharedData>();

const mainNavItems = computed(() => [
    { title: 'Generate', url: '/generate', icon: Sparkles },
    { title: 'History', url: '/generations', icon: Images },
    { title: 'Credits', url: '/credits', icon: Wallet },
    ...(page.props.auth.user?.is_admin ? [{ title: 'Admin report', url: '/admin/report', icon: BarChart3 }] : []),
]);
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="route('generations.create')">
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
            <Link
                v-if="page.props.balance"
                :href="route('credits.index')"
                class="mx-2 rounded-md border border-sidebar-border px-3 py-2 text-sm group-data-[collapsible=icon]:hidden"
            >
                <div class="text-xs text-muted-foreground">Balance</div>
                <div class="font-semibold tabular-nums">{{ page.props.balance.formatted }}</div>
            </Link>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
