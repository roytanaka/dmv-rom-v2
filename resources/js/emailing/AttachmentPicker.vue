<script setup lang="ts">
// The files an email carries, picked before it is sent: the Directory composer's and
// Communications' Post or email share it. Each file shows its name and size with a remove ×;
// Attach adds more. The parent owns the list (v-model) and the size limit.
import { formatFileSize } from '@/documents/fileSize';
import { type SharedData } from '@/types';
import { PhPaperclip, PhX } from '@phosphor-icons/vue';
import { usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';

const files = defineModel<File[]>({ required: true });

defineProps<{
    /** A muted note beside Attach. */
    hint?: string;
}>();

const page = usePage<SharedData>();

function onFiles(event: Event): void {
    const input = event.target as HTMLInputElement;
    files.value = [...files.value, ...Array.from(input.files ?? [])];
    input.value = '';
}

function remove(index: number): void {
    files.value = files.value.filter((_, i) => i !== index);
}
</script>

<template>
    <div class="flex flex-col gap-1">
        <ul v-if="files.length" class="flex flex-col gap-1">
            <li v-for="(file, index) in files" :key="index" class="flex items-center justify-between gap-2 text-sm">
                <span class="min-w-0 break-words"
                    >{{ file.name }} <span class="text-muted-foreground">({{ formatFileSize(file.size, page.props.locale) }})</span></span
                >
                <button
                    type="button"
                    class="text-muted-foreground hover:text-foreground inline-flex shrink-0 items-center justify-center pointer-coarse:size-11"
                    :aria-label="trans('broadcasts.composer.attachment_remove', { name: file.name })"
                    @click="remove(index)"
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
            <span v-if="hint" class="text-muted-foreground">{{ hint }}</span>
        </div>
    </div>
</template>
