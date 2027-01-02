<script setup lang="ts">
import AuthLayout from '@/layouts/auth/AuthSimpleLayout.vue';

defineProps<{
    title?: string;
    description?: string;
    localeSwitch?: boolean;
}>();
</script>

<template>
    <AuthLayout :title="title" :description="description" :locale-switch="localeSwitch">
        <slot />
    </AuthLayout>
</template>
