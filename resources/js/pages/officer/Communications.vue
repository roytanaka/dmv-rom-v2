<script setup lang="ts">
// Officer Tools › Communications (#1160, spec #1158, ADR-0043): one page an org-wide sender speaks
// to the whole DMV from, with a section index of its two tools.
//
// Post or email (ADR-0043 §2): one message to an org-wide Audience (the Directory composer's, less
// the hand-pick), sent as a Post on News, a Broadcast, or both. Post to News is offered only for
// All Members; attachments go with the email only. The button names what will happen. The server
// re-checks every rule and answers with what it sent, shown once.
//
// Flash Messages (#1161, ADR-0043 §3–§4): the live messages the viewer may change, with Edit and
// End now, and a New Flash Message button. The form is FlashMessageDialog.
import FlashMessageDialog, { type FlashAudienceOption, type FlashMessageRow } from '@/components/FlashMessageDialog.vue';
import FormSection from '@/components/FormSection.vue';
import FormSectionIndex from '@/components/FormSectionIndex.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import RichTextEditor from '@/emailing/RichTextEditor.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatDateOnly } from '@/lib/dates';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { PhPaperclip, PhX } from '@phosphor-icons/vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { trans, transChoice } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';

interface AudienceOption {
    key: string;
    parameter: string | null;
    label: string;
}

const props = defineProps<{
    audiences: AudienceOption[];
    sent: { posted: boolean; emailed: boolean; held: boolean; queued: number } | null;
    flash: { audiences: FlashAudienceOption[]; messages: FlashMessageRow[]; defaultEndsOn: string; signedAs: string };
}>();

const page = usePage<SharedData>();

const title = computed(() => trans('communications.title'));
const breadcrumbs = computed<BreadcrumbItem[]>(() => [{ title: title.value, href: route('officer.communications') }]);

const sections = computed(() => [
    { id: 'post-or-email', title: trans('communications.sections.post_or_email') },
    { id: 'flash-messages', title: trans('communications.sections.flash_messages') },
]);

// The To select holds an option's index; the form posts its key and parameter.
interface PostOrEmail {
    to: string;
    news: boolean;
    email: boolean;
    subject: string;
    body: string;
    attachments: File[];
}

const form = useForm<PostOrEmail>({
    to: '0',
    news: true,
    email: true,
    subject: '',
    body: '',
    attachments: [],
});

const chosen = computed<AudienceOption | null>(() => props.audiences[Number(form.to)] ?? null);
const canPost = computed(() => chosen.value?.key === 'all_members');

// A Post has no org-wide Audience but All Members (ADR-0040), so the tick goes off with it.
watch(canPost, (allowed) => {
    if (!allowed) form.news = false;
});

const sendLabel = computed(() => {
    if (form.news && form.email) return trans('communications.form.send_both');
    if (form.news) return trans('communications.form.send_post');
    return trans('communications.form.send_email');
});

const sendable = computed(
    () => chosen.value !== null && (form.news || form.email) && form.subject.trim() !== '' && form.body.replace(/<[^>]*>/g, '').trim() !== '',
);

function onFiles(event: Event): void {
    const input = event.target as HTMLInputElement;
    form.attachments = [...form.attachments, ...Array.from(input.files ?? [])];
    input.value = '';
}

function removeAttachment(index: number): void {
    form.attachments = form.attachments.filter((_, i) => i !== index);
}

function formatSize(bytes: number): string {
    return bytes < 1024 * 1024 ? `${Math.round(bytes / 1024)} KB` : `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

// What the last send did, read once from the redirect.
const sentMessage = computed(() => {
    const sent = props.sent;
    if (!sent) return '';
    const parts = [];
    if (sent.posted) parts.push(trans('communications.sent.posted'));
    if (sent.emailed) {
        parts.push(
            sent.held ? trans('communications.sent.held') : transChoice('communications.sent.emailed', sent.queued, { count: String(sent.queued) }),
        );
    }
    return parts.join(' ');
});

const attachmentsError = computed(() => {
    const errors = form.errors as Record<string, string | undefined>;
    return errors.attachments ?? Object.entries(errors).find(([field]) => field.startsWith('attachments.'))?.[1];
});

// Flash Messages: one dialog writes a new message or edits the chosen one.
const flashOpen = ref(false);
const flashEditing = ref<FlashMessageRow | null>(null);

function openFlash(message: FlashMessageRow | null): void {
    flashEditing.value = message;
    flashOpen.value = true;
}

function endFlash(message: FlashMessageRow): void {
    if (window.confirm(trans('communications.flash.end_confirm'))) {
        router.post(route('flash-messages.end', { flashMessage: message.id }), {}, { preserveScroll: true });
    }
}

function submit(): void {
    if (!sendable.value || form.processing) return;

    form.transform((data) => ({
        audience: chosen.value?.key,
        parameter: chosen.value?.parameter ?? '',
        news: data.news,
        email: data.email,
        subject: data.subject,
        body: data.body,
        attachments: data.email ? data.attachments : [],
    })).post(route('communications.store'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
}
</script>

<template>
    <Head :title="title" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex h-full flex-1 flex-col gap-6 p-4 sm:p-6">
            <h1 class="text-rom-ink text-2xl font-semibold">{{ title }}</h1>

            <div class="lg:grid lg:grid-cols-[13rem_minmax(0,1fr)] lg:items-start lg:gap-8">
                <FormSectionIndex :sections="sections" :min-sections="2" :label="trans('forms.sections')" :error-label="trans('forms.has_problem')" />

                <div class="flex max-w-3xl min-w-0 flex-col gap-6">
                    <FormSection id="post-or-email" :title="trans('communications.sections.post_or_email')">
                        <form class="flex flex-col gap-4" @submit.prevent="submit">
                            <div class="flex max-w-md flex-col gap-1.5">
                                <Label for="communications-to">{{ trans('communications.form.to') }}</Label>
                                <NativeSelect id="communications-to" v-model="form.to" class="w-full">
                                    <option
                                        v-for="(option, index) in audiences"
                                        :key="`${option.key}:${option.parameter ?? ''}`"
                                        :value="String(index)"
                                    >
                                        {{ option.label }}
                                    </option>
                                </NativeSelect>
                                <InputError :message="(form.errors as Record<string, string | undefined>).audience" />
                            </div>

                            <fieldset class="flex flex-col gap-2">
                                <legend class="mb-1.5 text-sm font-medium">{{ trans('communications.form.send_as') }}</legend>
                                <div v-if="canPost" class="flex items-center gap-2">
                                    <Checkbox id="communications-post" :checked="form.news" @update:checked="(on: boolean) => (form.news = on)" />
                                    <Label for="communications-post">{{ trans('communications.form.post') }}</Label>
                                </div>
                                <div class="flex items-center gap-2">
                                    <Checkbox id="communications-email" :checked="form.email" @update:checked="(on: boolean) => (form.email = on)" />
                                    <Label for="communications-email">{{ trans('communications.form.email') }}</Label>
                                </div>
                                <InputError :message="form.errors.news" />
                            </fieldset>

                            <div class="flex flex-col gap-1.5">
                                <Label for="communications-subject">{{ trans('communications.form.subject') }}</Label>
                                <Input id="communications-subject" v-model="form.subject" maxlength="255" />
                                <InputError :message="form.errors.subject" />
                            </div>

                            <div class="flex flex-col gap-1.5">
                                <Label>{{ trans('communications.form.message') }}</Label>
                                <RichTextEditor v-model="form.body" />
                                <InputError :message="form.errors.body" />
                            </div>

                            <div v-if="form.email" class="flex flex-col gap-1.5">
                                <Label>{{ trans('communications.form.attachments') }}</Label>
                                <ul v-if="form.attachments.length" class="flex flex-col gap-1">
                                    <li v-for="(file, index) in form.attachments" :key="index" class="flex items-center justify-between text-sm">
                                        <span
                                            >{{ file.name }} <span class="text-muted-foreground">({{ formatSize(file.size) }})</span></span
                                        >
                                        <button
                                            type="button"
                                            class="text-muted-foreground hover:text-foreground"
                                            :aria-label="trans('broadcasts.composer.attachment_remove', { name: file.name })"
                                            @click="removeAttachment(index)"
                                        >
                                            <PhX class="size-3" />
                                        </button>
                                    </li>
                                </ul>
                                <div class="flex flex-wrap items-center gap-3 text-sm">
                                    <label class="text-rom-slate inline-flex cursor-pointer items-center gap-1.5">
                                        <PhPaperclip class="size-4" />
                                        {{ trans('broadcasts.composer.attach') }}
                                        <input type="file" multiple class="sr-only" @change="onFiles" />
                                    </label>
                                    <span class="text-muted-foreground">{{ trans('communications.form.attachments_hint') }}</span>
                                </div>
                                <InputError :message="attachmentsError" />
                            </div>

                            <p v-if="form.email && page.props.composerEmailHeld" role="note" class="text-muted-foreground text-sm">
                                {{ trans('broadcasts.composer.email_held') }}
                            </p>

                            <div class="flex flex-wrap items-center gap-3">
                                <Button type="submit" :disabled="!sendable || form.processing">
                                    {{ form.processing ? trans('communications.form.sending') : sendLabel }}
                                </Button>
                                <p v-if="sentMessage && !form.isDirty" role="status" class="text-sm">{{ sentMessage }}</p>
                            </div>
                        </form>
                    </FormSection>

                    <FormSection id="flash-messages" :title="trans('communications.sections.flash_messages')">
                        <div class="flex flex-col gap-4">
                            <p class="text-muted-foreground text-sm">{{ trans('communications.flash.intro') }}</p>
                            <div>
                                <Button type="button" :disabled="!flash.audiences.length" @click="openFlash(null)">
                                    {{ trans('communications.flash.new') }}
                                </Button>
                            </div>

                            <p v-if="!flash.messages.length" class="text-muted-foreground text-sm">{{ trans('communications.flash.empty') }}</p>
                            <Table v-else>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>{{ trans('communications.flash.message') }}</TableHead>
                                        <TableHead>{{ trans('communications.flash.to') }}</TableHead>
                                        <TableHead>{{ trans('communications.flash.ends') }}</TableHead>
                                        <TableHead>{{ trans('communications.flash.by') }}</TableHead>
                                        <TableHead
                                            ><span class="sr-only">{{ trans('communications.flash.actions') }}</span></TableHead
                                        >
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    <TableRow v-for="message in flash.messages" :key="message.id">
                                        <TableCell class="max-w-xs truncate">{{ message.excerpt }}</TableCell>
                                        <TableCell>{{ message.to }}</TableCell>
                                        <TableCell class="whitespace-nowrap">{{ formatDateOnly(message.endsOn, page.props.locale) }}</TableCell>
                                        <TableCell>{{ message.author ?? '' }}</TableCell>
                                        <TableCell class="text-right whitespace-nowrap">
                                            <Button type="button" variant="link" size="sm" @click="openFlash(message)">
                                                {{ trans('communications.flash.edit_action') }}
                                            </Button>
                                            <Button type="button" variant="link" size="sm" @click="endFlash(message)">
                                                {{ trans('communications.flash.end_action') }}
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                </TableBody>
                            </Table>
                        </div>
                        <FlashMessageDialog
                            v-model:open="flashOpen"
                            :message="flashEditing"
                            :audiences="flash.audiences"
                            :default-ends-on="flash.defaultEndsOn"
                            :signed-as="flash.signedAs"
                        />
                    </FormSection>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
