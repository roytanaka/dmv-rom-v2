<script setup lang="ts">
import AppContent from '@/components/AppContent.vue';
import AppFooter from '@/components/AppFooter.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import BetaBanner from '@/components/BetaBanner.vue';
import FlashMessagesPopup from '@/components/FlashMessagesPopup.vue';
import ImpersonationToolbar from '@/components/ImpersonationToolbar.vue';
import TopBar from '@/components/TopBar.vue';
import type { BreadcrumbItemType } from '@/types';

interface Props {
    breadcrumbs?: BreadcrumbItemType[];
}

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});
</script>

<template>
    <AppShell>
        <!-- Full-width top bar spans above both the rail and the content. Sticky so it
             stays pinned while the page scrolls and the fixed rail (offset below it)
             remains aligned. Below lg it hides on scroll down (#740, in TopBar). -->
        <TopBar class="sticky top-0 z-30" />
        <div class="flex w-full flex-1">
            <AppSidebar />
            <AppContent>
                <!-- The Beta banner (#1178) heads the content column, not the page: above the
                     sticky top bar it would push the bar down past the fixed rail's offset. -->
                <BetaBanner closable />
                <AppSidebarHeader :breadcrumbs="breadcrumbs" />
                <slot />
                <AppFooter />
            </AppContent>
        </div>
        <ImpersonationToolbar />
        <FlashMessagesPopup />
    </AppShell>
</template>
