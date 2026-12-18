<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({ inheritAttrs: false });

defineProps<{ className?: HTMLAttributes['class'] }>();
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 32 32"
        aria-hidden="true"
        :class="className"
        v-bind="$attrs"
    >
        <rect width="32" height="32" rx="8" fill="#4338ca" />
        <path
            d="M22 8.5h-8.5a3.75 3.75 0 0 0 0 7.5h5a3.75 3.75 0 0 1 0 7.5H10"
            fill="none"
            stroke="#fff"
            stroke-width="2.6"
            stroke-linecap="round"
        />
        <circle cx="23.5" cy="12.5" r="1.5" fill="#a5f3d9" />
    </svg>
</template>
