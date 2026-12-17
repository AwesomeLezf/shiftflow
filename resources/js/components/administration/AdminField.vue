<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';

defineProps<{
    id: string;
    label: string;
    error?: string;
}>();
</script>

<template>
    <div class="grid content-start gap-2">
        <Label :for="id">{{ label }}</Label>
        <slot :error-id="error ? id + '-error' : undefined" />
        <InputError :id="id + '-error'" :message="error" />
    </div>
</template>
