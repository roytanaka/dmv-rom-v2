<script setup lang="ts">
// Add donor (#1210, ADR-0038 §16) on the roster of a Group that takes donors. The officer searches
// existing people first, by name or exact email: a match joins through the roster add with Donor
// standing and keeps their Category, and someone already on the roster is flagged. With no match,
// the form below creates a new Donor. The matches come by partial reload of `donorMatches`
// (ADR-0005), never with the page.
import DonorFieldInputs from '@/components/DonorFieldInputs.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { type DonorForm, type DonorMatch } from '@/types';
import { router, useForm } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { ref, watch } from 'vue';

const props = defineProps<{
    groupSlug: string;
    matches: DonorMatch[] | null;
}>();

const open = defineModel<boolean>('open', { required: true });

const search = ref('');
const searched = ref('');
const adding = ref<number | null>(null);

const form = useForm<DonorForm>({
    first_name: '',
    last_name: '',
    email: '',
    phone: '',
    alternate_phone: '',
    business_phone: '',
    membership_number: '',
});

watch(open, (isOpen) => {
    if (isOpen) {
        search.value = '';
        searched.value = '';
        form.reset();
        form.clearErrors();
    }
});

// Ask the server as the officer types, a beat after the last key. `preserveUrl` keeps the search
// out of the address bar.
let timer: ReturnType<typeof setTimeout> | undefined;
watch(search, (value) => {
    clearTimeout(timer);
    timer = setTimeout(() => {
        const text = value.trim();
        if (text.length < 2) {
            searched.value = '';
            return;
        }
        router.reload({
            only: ['donorMatches'],
            data: { donor_search: text },
            preserveUrl: true,
            onSuccess: () => (searched.value = text),
        });
    }, 300);
});

const addExisting = (match: DonorMatch) => {
    adding.value = match.id;
    router.post(
        route('group-members.store', { group: props.groupSlug }),
        { member_ids: [match.id], status: 'donor' },
        {
            preserveScroll: true,
            onSuccess: () => (open.value = false),
            onFinish: () => (adding.value = null),
        },
    );
};

const create = () => {
    form.post(route('group-donors.store', { group: props.groupSlug }), {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>{{ trans('group.donor.add_title') }}</DialogTitle>
            </DialogHeader>

            <div class="grid gap-2">
                <Label for="donor-search">{{ trans('group.donor.search') }}</Label>
                <Input id="donor-search" v-model="search" type="search" autocomplete="off" />
                <ul v-if="searched && matches?.length" class="divide-y rounded-md border">
                    <li v-for="match in matches" :key="match.id" class="flex items-center justify-between gap-3 px-3 py-2 text-sm">
                        <span>{{ match.last_name }}, {{ match.first_name }}</span>
                        <Badge v-if="match.on_roster" variant="secondary">{{ trans('group.donor.on_roster') }}</Badge>
                        <Button v-else type="button" size="sm" variant="outline" :disabled="adding !== null" @click="addExisting(match)">
                            {{ trans('group.donor.add_existing') }}
                        </Button>
                    </li>
                </ul>
                <p v-else-if="searched" class="text-muted-foreground text-sm">{{ trans('group.donor.no_matches') }}</p>
            </div>

            <form class="flex flex-col gap-4 border-t pt-4" @submit.prevent="create">
                <h3 class="text-sm font-medium">{{ trans('group.donor.new') }}</h3>
                <DonorFieldInputs :fields="form" :errors="form.errors" id-prefix="new-donor" />
                <div class="flex gap-2">
                    <Button type="submit" size="sm" :disabled="form.processing">{{ trans('group.donor.create') }}</Button>
                    <Button type="button" variant="ghost" size="sm" :disabled="form.processing" @click="open = false">
                        {{ trans('group.roster.cancel') }}
                    </Button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
