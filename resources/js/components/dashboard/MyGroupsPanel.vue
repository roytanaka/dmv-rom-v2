<script setup lang="ts">
// Dashboard panel 4 (PRD #814): the Member's own Groups as tiles (the legacy home grid).
// Server-built (PRD #209) from the shared `rail` prop that feeds the rail, so the tiles and the
// rail can never disagree; pre-localized, each tile carrying its Group's logo key (PRD #253).
// Browse Groups lives in the rail, not here. A Member in no Group sees the empty line.
import type { GroupNode } from '@/chrome/types';
import DashboardPanel from '@/components/dashboard/DashboardPanel.vue';
import GroupTile from '@/components/GroupTile.vue';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

const page = usePage<SharedData>();

const items = computed<GroupNode[]>(() => page.props.rail.myGroups?.items ?? []);

// Stable v-for key: href when the tile has one, else its verbatim name.
const tileKey = (item: GroupNode) => item.href ?? item.name;
</script>

<template>
    <DashboardPanel :heading="trans('dashboard.groups.heading')" :empty="trans('dashboard.groups.empty')" :is-empty="items.length === 0">
        <div class="grid grid-cols-4 gap-3 p-4 sm:grid-cols-5 sm:gap-4 sm:p-6 lg:grid-cols-6 xl:grid-cols-8">
            <GroupTile v-for="item in items" :key="tileKey(item)" :item="item" :localized="true" />
        </div>
    </DashboardPanel>
</template>
