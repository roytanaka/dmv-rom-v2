<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import DesignSystemLayout from '@/layouts/DesignSystemLayout.vue';
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

// The Flag status page at /flag-status (#1086, ADR-0042 §10) — super-tier only, behind the
// first Feature flag, on the bare layout. Read-only: flags are switched with `flags:switch` or
// the MCP tool. Cleanup issues link under `issuesUrl` (config `app.issues_url`).
interface Row {
    name: string;
    cleanupIssue: number | null;
    everyone: boolean;
    members: string[];
    groups: string[];
}

defineProps<{ rows: Row[]; issuesUrl: string }>();
</script>

<template>
    <Head :title="trans('flag_status.title')" />

    <DesignSystemLayout>
        <div class="flex flex-col gap-10">
            <header>
                <h1 class="text-2xl font-semibold">{{ trans('flag_status.title') }}</h1>
                <p class="text-muted-foreground mt-1 text-sm">{{ trans('flag_status.intro') }}</p>
            </header>

            <div class="overflow-x-auto rounded-lg border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{{ trans('flag_status.column.flag') }}</TableHead>
                            <TableHead>{{ trans('flag_status.column.on_for') }}</TableHead>
                            <TableHead>{{ trans('flag_status.column.cleanup_issue') }}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="row in rows" :key="row.name">
                            <TableCell class="font-mono">{{ row.name }}</TableCell>
                            <TableCell>
                                <Badge v-if="row.everyone" variant="success">{{ trans('flag_status.everyone') }}</Badge>
                                <div v-else-if="row.members.length || row.groups.length" class="flex flex-col gap-1">
                                    <span v-if="row.groups.length">{{ trans('flag_status.groups', { groups: row.groups.join(', ') }) }}</span>
                                    <span v-if="row.members.length" class="wrap-anywhere">{{ row.members.join(', ') }}</span>
                                </div>
                                <span v-else class="text-muted-foreground">{{ trans('flag_status.no_one') }}</span>
                            </TableCell>
                            <TableCell>
                                <a
                                    v-if="row.cleanupIssue"
                                    :href="`${issuesUrl}/${row.cleanupIssue}`"
                                    class="underline underline-offset-4"
                                    >#{{ row.cleanupIssue }}</a
                                >
                                <span v-else class="text-destructive">{{ trans('flag_status.no_issue') }}</span>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>
        </div>
    </DesignSystemLayout>
</template>
