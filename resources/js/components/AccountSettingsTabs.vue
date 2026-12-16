<script setup lang="ts">
// The Account settings section switch (#1079): Profile · Password · Skills, one route each,
// rendered through SectionTabs in its body placement like the Group pages (ADR-0013): tabs on
// a computer, the Section dropdown below lg. Hrefs are English-canonical; SectionTabs
// localises them so a French Member stays on the French twins (ADR-0008).
import type { NavNode } from '@/chrome/types';
import SectionTabs from '@/components/SectionTabs.vue';

const items: NavNode[] = [
    { href: '/settings/profile', labelKey: 'settings.nav.profile' },
    { href: '/settings/password', labelKey: 'settings.nav.password' },
    { href: '/settings/skills', labelKey: 'settings.nav.skills' },
];
</script>

<template>
    <SectionTabs :items="items" variant="body" />
</template>
