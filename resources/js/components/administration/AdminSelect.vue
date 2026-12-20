<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';

defineOptions({ inheritAttrs: false });
defineProps<{ id: string }>();
const model = defineModel<string | number | null>({ required: true });
</script>

<template>
    <div class="relative min-w-0">
        <select
            :id="id"
            v-model="model"
            v-bind="$attrs"
            class="h-9 w-full min-w-0 appearance-none truncate rounded-md border border-input bg-background py-1 ps-3 pe-9 text-sm text-foreground scheme-light shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-50 dark:scheme-dark"
        >
            <slot />
        </select>
        <ChevronDown
            aria-hidden="true"
            class="pointer-events-none absolute end-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
        />
    </div>
</template>
