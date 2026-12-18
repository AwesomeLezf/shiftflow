<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { useLocale } from '@/composables/useLocale';
import { decide } from '@/routes/approvals';

const props = defineProps<{
    requestId: number;
    stepId: number | null;
    returnToQueue?: boolean;
}>();
const { t } = useLocale();
const form = useForm({
    decision: 'approved' as 'approved' | 'rejected',
    comment: '',
    step_id: null as number | null,
    return_to_queue: props.returnToQueue ?? false,
});

function submit(decision: 'approved' | 'rejected') {
    form.decision = decision;
    form.step_id = props.stepId;
    form.patch(decide(props.requestId).url, {
        preserveScroll: true,
        onSuccess: () => form.reset('comment'),
    });
}
</script>

<template>
    <form class="grid gap-3" @submit.prevent>
        <InputError :message="form.errors.decision ?? form.errors.step_id" />
        <div class="grid gap-2">
            <Label for="approval-comment">{{ t('Comment (optional)') }}</Label>
            <textarea
                id="approval-comment"
                v-model="form.comment"
                rows="3"
                maxlength="1000"
                :aria-describedby="
                    form.errors.comment ? 'approval-comment-error' : undefined
                "
                class="w-full rounded-md border border-input bg-background px-3 py-2 text-sm focus-visible:outline-ring"
            />
            <InputError
                id="approval-comment-error"
                :message="form.errors.comment"
            />
        </div>
        <div class="flex flex-wrap gap-2">
            <Button
                type="button"
                :disabled="form.processing"
                @click="submit('approved')"
                >{{ t('Approve request') }}</Button
            >
            <Button
                type="button"
                variant="destructive"
                :disabled="form.processing"
                @click="submit('rejected')"
                >{{ t('Reject request') }}</Button
            >
        </div>
    </form>
</template>
