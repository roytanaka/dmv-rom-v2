<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import SiteStatusTabs from '@/components/SiteStatusTabs.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem, type SiteStatusTab } from '@/types';
import { Head } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed } from 'vue';

// The Help ledger (#520, ADR-0025 §9) — the super-tier "what have I lost track of" view, and
// the Site status row's Help ledger tab (#1169), so it carries the Site status title,
// breadcrumb and tab strip. The controller does all the judging; this screen only lays the
// manifest state out in one place. Its wording is translated; article slugs and page route
// names stay as the ledger reports them.
interface Row {
    slug: string;
    section: string;
    status: string;
    fr: string;
    requires: string[];
    route: string | null;
    enFile: boolean;
    frFile: boolean;
    screenshotsReferenced: number;
    screenshotsPresent: number;
}

interface Props {
    siteStatusTabs: SiteStatusTab[];
    counts: {
        articles: number;
        published: number;
        drafts: number;
        frenchReviewed: number;
    };
    rows: Row[];
    gaps: string[];
}

const props = defineProps<Props>();

// `computed` so the labels survive a full-page locale switch (the messages load async).
const title = computed(() => trans('site_status.title'));
const breadcrumbs = computed<BreadcrumbItem[]>(() => [{ title: title.value, href: props.siteStatusTabs[0]?.href ?? '' }]);

const summary = computed(() => [
    { key: 'articles', label: trans('help_status.counts.articles'), value: props.counts.articles },
    { key: 'published', label: trans('help_status.counts.published'), value: props.counts.published },
    { key: 'drafts', label: trans('help_status.counts.drafts'), value: props.counts.drafts },
    { key: 'french-reviewed', label: trans('help_status.counts.french_reviewed'), value: props.counts.frenchReviewed },
]);

const sectionLabel = (section: string) => trans(`help.section.${section}`);
const statusLabel = (status: string) => trans(status === 'published' ? 'help_status.status.published' : 'help_status.status.draft');
const frReviewed = (fr: string) => fr === 'reviewed';
const frLabel = (fr: string) => trans(frReviewed(fr) ? 'help_status.fr.reviewed' : 'help_status.fr.machine');
const frVariant = (fr: string) => (frReviewed(fr) ? 'success' : 'warning');
// The Required role badge's wording (help.required_role), so a role reads as it does on the article.
const requiresLabel = (requires: string[]) =>
    requires.length
        ? requires.map((role) => trans(`help.required_role.role.${role}`)).join(` ${trans('help.required_role.or')} `)
        : trans('help_status.every_member');
</script>

<template>
    <Head :title="title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-6 p-4 sm:p-6">
            <div>
                <h1 class="text-2xl font-semibold">{{ title }}</h1>
                <p class="text-muted-foreground mt-1 text-sm">{{ trans('help_status.subtitle') }}</p>
            </div>

            <SiteStatusTabs :tabs="siteStatusTabs" />

            <section class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                <div v-for="stat in summary" :key="stat.key" class="rounded-lg border p-4">
                    <div class="text-2xl font-semibold">{{ stat.value }}</div>
                    <div class="text-muted-foreground mt-1 text-sm">{{ stat.label }}</div>
                </div>
            </section>

            <section class="flex flex-col gap-3">
                <h2 class="text-lg font-semibold">{{ trans('help_status.articles') }}</h2>
                <div class="overflow-x-auto rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{{ trans('help_status.column.article') }}</TableHead>
                                <TableHead class="hidden md:table-cell">{{ trans('help_status.column.section') }}</TableHead>
                                <TableHead>{{ trans('help_status.column.status') }}</TableHead>
                                <TableHead class="hidden md:table-cell">{{ trans('help_status.column.french') }}</TableHead>
                                <TableHead class="hidden lg:table-cell">{{ trans('help_status.column.required_role') }}</TableHead>
                                <TableHead class="hidden lg:table-cell">{{ trans('help_status.column.page') }}</TableHead>
                                <TableHead class="hidden md:table-cell">{{ trans('help_status.column.files') }}</TableHead>
                                <TableHead class="hidden md:table-cell">{{ trans('help_status.column.screenshots') }}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-for="row in rows" :key="row.slug">
                                <TableCell>
                                    <span class="font-medium">{{ row.slug }}</span>
                                    <!-- On a phone the other columns hide; their facts ride under the name. -->
                                    <div class="text-muted-foreground mt-1 flex flex-col gap-1 text-sm md:hidden">
                                        <span>{{ sectionLabel(row.section) }}</span>
                                        <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                            <Badge :variant="frVariant(row.fr)">
                                                {{ trans('help_status.fr_badge', { state: frLabel(row.fr) }) }}
                                            </Badge>
                                            <span>
                                                <span :class="row.enFile ? '' : 'text-destructive'">EN</span>
                                                <span> · </span>
                                                <span :class="row.frFile ? '' : 'text-destructive'">FR</span>
                                            </span>
                                            <span :class="row.screenshotsPresent < row.screenshotsReferenced ? 'text-destructive' : ''">
                                                {{
                                                    trans('help_status.screenshots_count', {
                                                        present: String(row.screenshotsPresent),
                                                        referenced: String(row.screenshotsReferenced),
                                                    })
                                                }}
                                            </span>
                                        </span>
                                    </div>
                                    <div class="text-muted-foreground mt-1 flex flex-col gap-1 text-sm wrap-anywhere lg:hidden">
                                        <span>{{ requiresLabel(row.requires) }}</span>
                                        <span v-if="row.route" class="font-mono">{{ row.route }}</span>
                                    </div>
                                </TableCell>
                                <TableCell class="hidden md:table-cell">{{ sectionLabel(row.section) }}</TableCell>
                                <TableCell>
                                    <Badge :variant="row.status === 'published' ? 'success' : 'secondary'">
                                        {{ statusLabel(row.status) }}
                                    </Badge>
                                </TableCell>
                                <TableCell class="hidden md:table-cell">
                                    <Badge :variant="frVariant(row.fr)">
                                        {{ frLabel(row.fr) }}
                                    </Badge>
                                </TableCell>
                                <TableCell class="hidden lg:table-cell">
                                    <span :class="row.requires.length ? '' : 'text-muted-foreground'">{{ requiresLabel(row.requires) }}</span>
                                </TableCell>
                                <TableCell class="hidden lg:table-cell">
                                    <span v-if="row.route" class="font-mono text-sm">{{ row.route }}</span>
                                    <span v-else class="text-muted-foreground">—</span>
                                </TableCell>
                                <TableCell class="hidden md:table-cell">
                                    <span :class="row.enFile ? '' : 'text-destructive'">EN</span>
                                    <span class="text-muted-foreground"> · </span>
                                    <span :class="row.frFile ? '' : 'text-destructive'">FR</span>
                                </TableCell>
                                <TableCell class="hidden md:table-cell">
                                    <span :class="row.screenshotsPresent < row.screenshotsReferenced ? 'text-destructive' : ''">
                                        {{ row.screenshotsPresent }} / {{ row.screenshotsReferenced }}
                                    </span>
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>
            </section>

            <section class="flex flex-col gap-3">
                <h2 class="text-lg font-semibold">{{ trans('help_status.gaps.title') }}</h2>
                <p class="text-muted-foreground text-sm">{{ trans('help_status.gaps.body') }}</p>
                <ul v-if="gaps.length" class="flex flex-wrap gap-2">
                    <li v-for="name in gaps" :key="name">
                        <span class="bg-muted rounded px-2 py-1 font-mono text-sm">{{ name }}</span>
                    </li>
                </ul>
                <p v-else class="text-muted-foreground text-sm">{{ trans('help_status.gaps.none') }}</p>
            </section>
        </div>
    </AppLayout>
</template>
