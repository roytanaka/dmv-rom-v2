<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import DesignSystemLayout from '@/layouts/DesignSystemLayout.vue';
import { Head } from '@inertiajs/vue3';

// The Flag status page at /flag-status (#1086, ADR-0042 §10) — super-tier only, behind the
// first Feature flag. English-only on the bare layout, like the Help ledger. Read-only: flags
// are switched with `flags:switch` or the MCP tool.
interface Row {
    name: string;
    cleanupIssue: number | null;
    everyone: boolean;
    members: string[];
    groups: string[];
}

defineProps<{ rows: Row[] }>();
</script>

<template>
    <Head title="Feature flags" />

    <DesignSystemLayout>
        <div class="flex flex-col gap-10">
            <header>
                <h1 class="text-2xl font-semibold">Feature flags</h1>
                <p class="text-muted-foreground mt-1 text-sm">Every flag, who it is on for, and the issue that removes it.</p>
            </header>

            <div class="overflow-x-auto rounded-lg border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Flag</TableHead>
                            <TableHead>On for</TableHead>
                            <TableHead>Cleanup issue</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="row in rows" :key="row.name">
                            <TableCell class="font-mono">{{ row.name }}</TableCell>
                            <TableCell>
                                <Badge v-if="row.everyone" variant="success">Everyone</Badge>
                                <div v-else-if="row.members.length || row.groups.length" class="flex flex-col gap-1">
                                    <span v-if="row.groups.length">Groups: {{ row.groups.join(', ') }}</span>
                                    <span v-if="row.members.length" class="wrap-anywhere">{{ row.members.join(', ') }}</span>
                                </div>
                                <span v-else class="text-muted-foreground">No one</span>
                            </TableCell>
                            <TableCell>
                                <a
                                    v-if="row.cleanupIssue"
                                    :href="`https://github.com/roytanaka/dmv-rom-v2/issues/${row.cleanupIssue}`"
                                    class="underline underline-offset-4"
                                    >#{{ row.cleanupIssue }}</a
                                >
                                <span v-else class="text-destructive">None</span>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>
        </div>
    </DesignSystemLayout>
</template>
