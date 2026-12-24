<script setup lang="ts">
// One message in the Flash Message pop-up (#1162, ADR-0043 §5): its Audience, the sanitised body
// clamped to a few lines with Read more / Show less, the sender, and Don't show again. Once hidden
// it reads "This message won't pop up again" with Undo while the dialog is open.
import SavedHtml from '@/components/SavedHtml.vue';
import { Button } from '@/components/ui/button';
import { trans } from 'laravel-vue-i18n';
import { computed, onBeforeUnmount, onMounted, ref, type ComponentPublicInstance } from 'vue';

export interface FlashPopupMessage {
    id: number;
    to: string;
    /** The sender's name; null for an imported Legacy message with no author (#1136). */
    from: string | null;
    body: string;
}

defineProps<{ message: FlashPopupMessage; hidden: boolean; busy: boolean }>();
const emit = defineEmits<{ (e: 'hide'): void; (e: 'undo'): void }>();

// The body is clamped by CSS; Read more shows only when the clamp hides something (as PostCard).
const saved = ref<ComponentPublicInstance | null>(null);
const body = computed(() => saved.value?.$el as HTMLElement | undefined);
const expanded = ref(false);
const clamped = ref(false);
let observer: ResizeObserver | null = null;

function measure(): void {
    if (body.value && !expanded.value) {
        clamped.value = body.value.scrollHeight > body.value.clientHeight + 1;
    }
}

onMounted(() => {
    measure();
    if (body.value && typeof ResizeObserver !== 'undefined') {
        observer = new ResizeObserver(measure);
        observer.observe(body.value);
    }
});

onBeforeUnmount(() => observer?.disconnect());
</script>

<template>
    <article class="flex flex-col gap-2 border-b py-4 last:border-b-0" :data-flash-message="message.id">
        <p class="text-muted-foreground text-xs font-medium tracking-wide uppercase">
            {{ trans('communications.popup.to', { audience: message.to }) }}
        </p>

        <p v-if="hidden" class="text-muted-foreground flex flex-wrap items-center gap-x-2 text-sm">
            {{ trans('communications.popup.hidden') }}
            <Button type="button" variant="link" size="sm" class="h-auto px-0" :disabled="busy" @click="emit('undo')">
                {{ trans('communications.popup.undo') }}
            </Button>
        </p>

        <template v-else>
            <!-- Sanitised server-side (HtmlSanitizer, images stripped). -->
            <SavedHtml
                :id="`flash-message-${message.id}-body`"
                ref="saved"
                class="prose prose-sm text-rom-ink max-w-none [overflow-wrap:anywhere]"
                :class="{ 'line-clamp-4': !expanded }"
                :html="message.body"
            />
            <Button
                v-if="clamped || expanded"
                type="button"
                variant="link"
                size="sm"
                class="h-auto self-start px-0"
                :aria-expanded="expanded"
                :aria-controls="`flash-message-${message.id}-body`"
                @click="expanded = !expanded"
            >
                {{ expanded ? trans('communications.popup.show_less') : trans('communications.popup.read_more') }}
            </Button>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <span class="text-muted-foreground text-sm">{{ message.from }}</span>
                <Button type="button" variant="outline" :disabled="busy" @click="emit('hide')">
                    {{ trans('communications.popup.hide') }}
                </Button>
            </div>
        </template>
    </article>
</template>
