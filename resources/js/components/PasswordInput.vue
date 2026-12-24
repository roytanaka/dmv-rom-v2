<script setup lang="ts">
// A password field with its own Show password button (#1243). Attributes go to the field; `class`
// goes to the box around both, so a margin moves the button with it.
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { PhEye, PhEyeSlash } from '@phosphor-icons/vue';
import { trans } from 'laravel-vue-i18n';
import { ref, type HTMLAttributes } from 'vue';

defineOptions({ inheritAttrs: false });

const props = defineProps<{ class?: HTMLAttributes['class'] }>();
const model = defineModel<string>();

const input = ref<InstanceType<typeof Input>>();
const shown = ref(false);

defineExpose({ focus: () => (input.value?.$el as HTMLInputElement | undefined)?.focus() });
</script>

<template>
    <div :class="cn('relative', props.class)">
        <Input v-bind="$attrs" ref="input" v-model="model" :type="shown ? 'text' : 'password'" class="pr-11" />
        <!-- The field's own tabindex: on a page with a numbered tab order the button comes right after it. -->
        <button
            type="button"
            :tabindex="$attrs.tabindex as number"
            class="text-muted-foreground hover:text-foreground absolute inset-y-0 right-0 flex items-center justify-center px-3 pointer-coarse:w-11 pointer-coarse:px-0"
            :aria-label="shown ? trans('auth.login.hide_password') : trans('auth.login.show_password')"
            :aria-pressed="shown"
            @click="shown = !shown"
        >
            <PhEyeSlash v-if="shown" class="h-5 w-5" />
            <PhEye v-else class="h-5 w-5" />
        </button>
    </div>
</template>
