<script setup lang="ts">
// The Site status tab switch (#1167, GLOSSARY "Site status"): Mail · Help ledger · Download log ·
// Flags, one route each, rendered through SectionTabs in its body placement so the strip
// collapses to a single trigger below lg. A thin wrapper, like DmvSettingsTabs. The server sends
// only the tabs this viewer may open, in order, with localized hrefs (App\Support\SiteStatus);
// a lone tab is not a menu, so the strip is hidden while only one is visible.
import SectionTabs from '@/components/SectionTabs.vue';
import type { NavNode } from '@/chrome/types';
import type { SiteStatusTab } from '@/types';
import { computed } from 'vue';

const props = defineProps<{ tabs: SiteStatusTab[] }>();

const items = computed<NavNode[]>(() => props.tabs.map((tab) => ({ href: tab.href, labelKey: tab.labelKey })));
</script>

<template>
    <SectionTabs v-if="tabs.length > 1" :items="items" variant="body" />
</template>
