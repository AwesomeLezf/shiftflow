<script setup lang="ts">
import { watch } from 'vue';
import AdminDeleteButton from '@/components/administration/AdminDeleteButton.vue';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/composables/useLocale';

const props = withDefaults(
    defineProps<{
        ids: number[];
        url: string;
        field?: string;
        description?: string;
    }>(),
    { field: 'ids' },
);

const selected = defineModel<number[]>({ required: true });
const { t } = useLocale();

watch(
    () => props.ids.join(','),
    () => {
        selected.value = [];
    },
);
</script>

<template>
    <div
        v-if="ids.length"
        class="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card px-4 py-3"
    >
        <label class="inline-flex items-center gap-2 text-sm font-medium">
            <input
                type="checkbox"
                class="size-4 accent-primary"
                :checked="selected.length === ids.length"
                :indeterminate.prop="
                    selected.length > 0 && selected.length < ids.length
                "
                @change="
                    selected = ($event.target as HTMLInputElement).checked
                        ? [...ids]
                        : []
                "
            />
            {{ t('Select all on this page') }}
        </label>
        <div v-if="selected.length" class="flex flex-wrap items-center gap-2">
            <p class="text-sm text-muted-foreground" aria-live="polite">
                {{
                    t('Selected: :count').replace(
                        ':count',
                        String(selected.length),
                    )
                }}
            </p>
            <Button type="button" variant="outline" @click="selected = []">
                {{ t('Clear selection') }}
            </Button>
            <AdminDeleteButton
                :name="t('selected records') + ' (' + selected.length + ')'"
                :url="url"
                :label="t('Delete selected')"
                :data="{ [field]: selected }"
                :description="
                    description ??
                    'This will permanently delete the selected records.'
                "
                @deleted="selected = []"
            />
        </div>
    </div>
</template>
