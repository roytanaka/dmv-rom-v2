<script setup lang="ts">
// The Emergency information page (#1208, ADR-0038 §4): every Current Member's photo, phones,
// emergency contact and home address, for the Security desk and member administration. Read-only. The server sends every row;
// the last-name search filters them here. Print hands the page to the browser: the app chrome, the
// toolbar and the search carry `print:hidden`, and every column prints. Below `md` the row's facts
// ride under the name (docs/conventions.md § Tables on small screens). Names are content.
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AppLayout from '@/layouts/AppLayout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/vue3';
import { PhPrinter } from '@phosphor-icons/vue';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

interface Row {
    id: number;
    first_name: string;
    last_name: string;
    phone: string | null;
    alternate_phone: string | null;
    business_phone: string | null;
    emergency_contact: string | null;
    emergency_contact_number: string | null;
    // The address lines (street, "city, province", postal code); empty when none is on file.
    address: string[];
    photo: string | null;
}

const props = defineProps<{ members: Row[] }>();

// `computed` so the labels survive a full-page locale switch (the messages load async).
const title = computed(() => trans('emergency.title'));
const breadcrumbs = computed<BreadcrumbItem[]>(() => [{ title: title.value, href: route('officer.members.emergency') }]);

const term = ref('');
const rows = computed(() => {
    const q = term.value.trim().toLocaleLowerCase();
    return q === '' ? props.members : props.members.filter((member) => member.last_name.toLocaleLowerCase().startsWith(q));
});

const print = () => window.print();
</script>

<template>
    <Head :title="title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-6 p-4 sm:p-6">
            <header class="flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-rom-ink text-2xl font-semibold">{{ title }}</h1>
                <Button variant="outline" type="button" class="print:hidden" @click="print">
                    <PhPrinter aria-hidden="true" />
                    {{ trans('emergency.print') }}
                </Button>
            </header>

            <div class="flex max-w-md flex-col gap-1.5 print:hidden" role="search">
                <Label for="emergency-search">{{ trans('emergency.search_last_name') }}</Label>
                <Input id="emergency-search" v-model="term" type="search" autocomplete="off" />
            </div>

            <Table v-if="rows.length > 0">
                <TableHeader>
                    <TableRow>
                        <TableHead class="w-12"
                            ><span class="sr-only">{{ trans('emergency.column.photo') }}</span></TableHead
                        >
                        <TableHead>{{ trans('emergency.column.name') }}</TableHead>
                        <TableHead class="hidden md:table-cell print:table-cell">{{ trans('emergency.column.phone') }}</TableHead>
                        <TableHead class="hidden lg:table-cell print:table-cell">{{ trans('emergency.column.alternate_phone') }}</TableHead>
                        <TableHead class="hidden lg:table-cell print:table-cell">{{ trans('emergency.column.business_phone') }}</TableHead>
                        <TableHead class="hidden md:table-cell print:table-cell">{{ trans('emergency.column.emergency_contact') }}</TableHead>
                        <TableHead class="hidden md:table-cell print:table-cell">{{ trans('emergency.column.emergency_contact_number') }}</TableHead>
                        <TableHead class="hidden lg:table-cell print:table-cell">{{ trans('emergency.column.address') }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="member in rows" :key="member.id">
                        <TableCell>
                            <Avatar size="sm">
                                <AvatarImage v-if="member.photo" :src="member.photo" :alt="`${member.first_name} ${member.last_name}`" />
                                <AvatarFallback>{{ `${member.first_name.charAt(0)}${member.last_name.charAt(0)}`.toUpperCase() }}</AvatarFallback>
                            </Avatar>
                        </TableCell>
                        <TableCell class="whitespace-normal">
                            <span class="font-medium">{{ member.last_name }}, {{ member.first_name }}</span>
                            <span class="text-muted-foreground mt-1 flex flex-col gap-1 text-sm lg:hidden print:hidden">
                                <a v-if="member.phone" :href="`tel:${member.phone}`" class="md:hidden">{{ member.phone }}</a>
                                <a v-if="member.alternate_phone" :href="`tel:${member.alternate_phone}`">{{ member.alternate_phone }}</a>
                                <a v-if="member.business_phone" :href="`tel:${member.business_phone}`">{{ member.business_phone }}</a>
                                <span v-if="member.emergency_contact || member.emergency_contact_number" class="md:hidden">
                                    {{ trans('emergency.contact_line', { name: member.emergency_contact ?? '' }) }}
                                    <a v-if="member.emergency_contact_number" :href="`tel:${member.emergency_contact_number}`">{{
                                        member.emergency_contact_number
                                    }}</a>
                                </span>
                                <span v-if="member.address.length > 0" class="flex flex-col">
                                    <span v-for="(line, i) in member.address" :key="i">{{ line }}</span>
                                </span>
                            </span>
                        </TableCell>
                        <TableCell class="hidden md:table-cell print:table-cell"
                            ><a v-if="member.phone" :href="`tel:${member.phone}`">{{ member.phone }}</a></TableCell
                        >
                        <TableCell class="hidden lg:table-cell print:table-cell"
                            ><a v-if="member.alternate_phone" :href="`tel:${member.alternate_phone}`">{{ member.alternate_phone }}</a></TableCell
                        >
                        <TableCell class="hidden lg:table-cell print:table-cell"
                            ><a v-if="member.business_phone" :href="`tel:${member.business_phone}`">{{ member.business_phone }}</a></TableCell
                        >
                        <TableCell class="hidden whitespace-normal md:table-cell print:table-cell">{{ member.emergency_contact }}</TableCell>
                        <TableCell class="hidden md:table-cell print:table-cell"
                            ><a v-if="member.emergency_contact_number" :href="`tel:${member.emergency_contact_number}`">{{
                                member.emergency_contact_number
                            }}</a></TableCell
                        >
                        <TableCell class="hidden whitespace-normal lg:table-cell print:table-cell">
                            <span v-for="(line, i) in member.address" :key="i" class="block">{{ line }}</span>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>

            <p v-else class="text-muted-foreground py-12 text-center text-base">
                {{ trans(members.length > 0 ? 'emergency.no_match' : 'emergency.empty') }}
            </p>
        </div>
    </AppLayout>
</template>
