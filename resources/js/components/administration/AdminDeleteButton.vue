<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useLocale } from '@/composables/useLocale';

const props = defineProps<{
    name: string;
    url: string;
    description?: string;
    label?: string;
    data?: Record<string, number[]>;
    className?: string;
}>();
const emit = defineEmits<{ deleted: [] }>();
const { t } = useLocale();
const open = ref(false);
const form = useForm({ deletion: '' });

function confirm() {
    form.transform(() => props.data ?? {}).delete(props.url, {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            emit('deleted');
        },
    });
}
</script>

<template>
    <Dialog v-model:open="open" @update:open="form.clearErrors()">
        <DialogTrigger as-child>
            <Button
                type="button"
                variant="destructive"
                class="bg-red-700 text-white hover:bg-red-800 dark:bg-red-700 dark:hover:bg-red-800"
                :class="className"
                :aria-label="label ?? t('Delete :name').replace(':name', name)"
            >
                {{ label ?? t('Delete') }}
            </Button>
        </DialogTrigger>
        <DialogContent :show-close-button="false">
            <DialogHeader>
                <DialogTitle class="wrap-anywhere">
                    {{ t('Delete :name?').replace(':name', name) }}
                </DialogTitle>
                <DialogDescription>
                    {{
                        t(
                            description ??
                                'This will permanently delete the record.',
                        )
                    }}
                </DialogDescription>
            </DialogHeader>
            <InputError
                :message="form.errors.deletion"
                class="wrap-anywhere"
                role="alert"
            />
            <DialogFooter>
                <DialogClose as-child>
                    <Button type="button" variant="outline">{{
                        t('Cancel')
                    }}</Button>
                </DialogClose>
                <Button
                    type="button"
                    variant="destructive"
                    class="bg-red-700 text-white hover:bg-red-800 dark:bg-red-700 dark:hover:bg-red-800"
                    :disabled="form.processing"
                    @click="confirm"
                >
                    {{ t('Confirm deletion') }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
