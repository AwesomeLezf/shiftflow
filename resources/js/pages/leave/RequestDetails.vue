<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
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
import { Label } from '@/components/ui/label';
import { useLeaveFormat } from '@/composables/useLeaveFormat';
import { useLocale } from '@/composables/useLocale';
import { decide, index as approvals } from '@/routes/approvals';
import { store as withdraw } from '@/routes/leave-requests/withdrawal';
import { index as myRequests } from '@/routes/leave-requests';
import { show as downloadAttachment } from '@/routes/leave-requests/attachments';
import { requestStatusLabels, unitLabels } from '@/types/leave';
import type { LeaveRequestDetails } from '@/types/leave';

const props = defineProps<{
    leaveRequest: LeaveRequestDetails;
    canDecide: boolean;
    canWithdraw: boolean;
    reason: string | null;
    attachments: { id: number; name: string }[];
}>();
const { locale, t } = useLocale();
const { formatDate, formatAmount } = useLeaveFormat();
const page = usePage();
const eventDate = computed(
    () =>
        new Intl.DateTimeFormat(locale.value, {
            dateStyle: 'medium',
            timeStyle: 'short',
            timeZone: props.leaveRequest.timezone,
        }),
);
const form = useForm({
    decision: 'approved' as 'approved' | 'rejected',
    comment: '',
    step_id: null as number | null,
});

const confirmingWithdrawal = ref(false);
const withdrawal = useForm({ withdrawal: '' });

function withdrawRequest() {
    withdrawal.post(withdraw(props.leaveRequest.id).url, {
        preserveScroll: true,
        onSuccess: () => {
            confirmingWithdrawal.value = false;
        },
    });
}

function submit(decision: 'approved' | 'rejected') {
    form.decision = decision;
    form.step_id = props.leaveRequest.approval_step?.id ?? null;
    form.patch(decide(props.leaveRequest.id).url, {
        preserveScroll: true,
        onSuccess: () => form.reset('comment'),
    });
}
</script>

<template>
    <Head :title="t('Request details')" />
    <section class="grid max-w-3xl gap-5 p-4 sm:p-6">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold">{{ t('Request details') }}</h1>
            <div class="flex flex-wrap gap-2">
                <Button as-child variant="outline"
                    ><Link :href="myRequests()">{{
                        t('My requests')
                    }}</Link></Button
                >
                <Button
                    v-if="page.props.auth.canViewApprovals"
                    as-child
                    variant="outline"
                    ><Link :href="approvals()">{{
                        t('Approvals')
                    }}</Link></Button
                >
            </div>
        </header>

        <section class="grid gap-4 rounded-xl border bg-card p-4 sm:p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="font-semibold">
                    {{ leaveRequest.leave_type.name }}
                </h2>
                <Badge variant="secondary">{{
                    t(requestStatusLabels[leaveRequest.status])
                }}</Badge>
            </div>
            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-muted-foreground">{{ t('Employee') }}</dt>
                    <dd>{{ leaveRequest.employee.user.name }}</dd>
                </div>
                <div v-if="leaveRequest.substitute">
                    <dt class="text-muted-foreground">{{ t('Substitute') }}</dt>
                    <dd>{{ leaveRequest.substitute.user.name }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">{{ t('Dates') }}</dt>
                    <dd>
                        <time :datetime="leaveRequest.starts_on">{{
                            formatDate(leaveRequest.starts_on)
                        }}</time>
                        <template
                            v-if="
                                leaveRequest.starts_on !== leaveRequest.ends_on
                            "
                        >
                            –
                            <time :datetime="leaveRequest.ends_on">{{
                                formatDate(leaveRequest.ends_on)
                            }}</time>
                        </template>
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">
                        {{ t('Requested amount') }}
                    </dt>
                    <dd>
                        {{ formatAmount(leaveRequest.amount_hundredths) }} ·
                        {{ t(unitLabels[leaveRequest.unit]) }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">{{ t('Approver') }}</dt>
                    <dd>
                        {{
                            leaveRequest.approval_step?.assignees?.length
                                ? leaveRequest.approval_step.assignees
                                      .map((person) => person.user.name)
                                      .join(', ')
                                : (leaveRequest.approval_step?.approver?.user
                                      .name ??
                                  t(
                                      leaveRequest.leave_approval_workflow_version_id
                                          ? 'Automatic approval'
                                          : 'Unassigned',
                                  ))
                        }}
                    </dd>
                </div>
            </dl>
            <div
                v-if="leaveRequest.reservations.length"
                class="overflow-x-auto"
            >
                <table class="w-full text-left text-sm">
                    <thead class="bg-muted/50">
                        <tr>
                            <th scope="col" class="p-2">
                                {{ t('Balance year') }}
                            </th>
                            <th scope="col" class="p-2">
                                {{ t('Balance pool') }}
                            </th>
                            <th scope="col" class="p-2">{{ t('Amount') }}</th>
                            <th scope="col" class="p-2">
                                {{ t('Balance impact') }}
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="reservation in leaveRequest.reservations"
                            :key="reservation.id"
                            class="border-t"
                        >
                            <th scope="row" class="p-2">
                                {{ reservation.balance.year }}
                            </th>
                            <td class="p-2">
                                {{ reservation.balance.leave_type.name }}
                            </td>
                            <td class="p-2 tabular-nums">
                                {{
                                    formatAmount(reservation.amount_hundredths)
                                }}
                            </td>
                            <td class="p-2">
                                {{
                                    t(
                                        reservation.usage
                                            ? 'Used'
                                            : leaveRequest.status === 'pending'
                                              ? 'Reserved'
                                              : 'Released',
                                    )
                                }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section
            v-if="reason || attachments.length"
            class="grid gap-4 rounded-xl border bg-card p-4 sm:p-5"
        >
            <div v-if="reason" class="grid gap-1">
                <h2 class="font-semibold">{{ t('Reason') }}</h2>
                <p class="text-sm wrap-anywhere whitespace-pre-wrap">
                    {{ reason }}
                </p>
            </div>
            <div v-if="attachments.length" class="grid gap-1">
                <h2 class="font-semibold">{{ t('Attachments') }}</h2>
                <ul class="grid gap-1 text-sm">
                    <li v-for="file in attachments" :key="file.id">
                        <a
                            :href="
                                downloadAttachment({
                                    leaveRequest: leaveRequest.id,
                                    attachment: file.id,
                                }).url
                            "
                            class="wrap-anywhere underline"
                            >{{ file.name }}</a
                        >
                    </li>
                </ul>
            </div>
        </section>

        <section class="grid gap-3 rounded-xl border bg-card p-4 sm:p-5">
            <h2 class="font-semibold">{{ t('History') }}</h2>
            <ol class="grid gap-3 text-sm">
                <li class="grid gap-1">
                    <span class="font-medium">{{
                        t('Request submitted')
                    }}</span>
                    <time
                        :datetime="leaveRequest.created_at"
                        class="text-muted-foreground"
                        >{{
                            eventDate.format(new Date(leaveRequest.created_at))
                        }}</time
                    >
                </li>
                <li
                    v-for="step in leaveRequest.approval_steps"
                    :key="step.id"
                    class="grid gap-1"
                >
                    <span class="font-medium">
                        {{ t('Approval step') }} {{ step.position }} ·
                        {{
                            t(
                                step.status === 'pending' && !step.is_current
                                    ? leaveRequest.status !== 'pending'
                                        ? 'Not reached'
                                        : 'Waiting for previous step'
                                    : requestStatusLabels[step.status],
                            )
                        }}
                        <template v-if="step.decided_by">
                            · {{ step.decided_by.name }}</template
                        >
                    </span>
                    <time
                        v-if="step.decided_at"
                        :datetime="step.decided_at"
                        class="text-muted-foreground"
                    >
                        {{ eventDate.format(new Date(step.decided_at)) }}
                    </time>
                    <p
                        v-if="step.comment"
                        class="wrap-anywhere whitespace-pre-wrap"
                    >
                        {{ step.comment }}
                    </p>
                </li>
                <li
                    v-if="
                        !leaveRequest.approval_steps.length &&
                        leaveRequest.leave_approval_workflow_version_id
                    "
                    class="font-medium"
                >
                    {{ t('Approved automatically') }}
                </li>
                <li v-if="leaveRequest.withdrawn_at" class="grid gap-1">
                    <span class="font-medium">{{
                        t(requestStatusLabels[leaveRequest.status])
                    }}</span>
                    <time
                        :datetime="leaveRequest.withdrawn_at"
                        class="text-muted-foreground"
                        >{{
                            eventDate.format(
                                new Date(leaveRequest.withdrawn_at),
                            )
                        }}</time
                    >
                </li>
            </ol>
        </section>

        <Dialog v-if="canWithdraw" v-model:open="confirmingWithdrawal">
            <DialogTrigger as-child>
                <Button class="w-fit" variant="outline">{{
                    t(
                        leaveRequest.status === 'approved'
                            ? 'Cancel approved leave'
                            : 'Withdraw request',
                    )
                }}</Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{
                        t(
                            leaveRequest.status === 'approved'
                                ? 'Cancel approved leave'
                                : 'Withdraw request',
                        )
                    }}</DialogTitle>
                    <DialogDescription>{{
                        t(
                            leaveRequest.status === 'approved'
                                ? 'Cancel this leave and return the used balance?'
                                : 'Withdraw this request and release its reservation?',
                        )
                    }}</DialogDescription>
                </DialogHeader>
                <InputError :message="withdrawal.errors.withdrawal" />
                <DialogFooter>
                    <DialogClose as-child
                        ><Button variant="outline">{{
                            t('Keep request')
                        }}</Button></DialogClose
                    >
                    <Button
                        variant="destructive"
                        :disabled="withdrawal.processing"
                        @click="withdrawRequest"
                        >{{ t('Confirm withdrawal') }}</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <InputError :message="form.errors.decision ?? form.errors.step_id" />
        <section
            v-if="canDecide"
            class="grid gap-4 rounded-xl border bg-card p-4 sm:p-5"
        >
            <h2 class="font-semibold">{{ t('Make a decision') }}</h2>
            <form class="grid gap-3" @submit.prevent>
                <div class="grid gap-2">
                    <Label for="approval-comment">{{
                        t('Comment (optional)')
                    }}</Label>
                    <textarea
                        id="approval-comment"
                        v-model="form.comment"
                        rows="3"
                        maxlength="1000"
                        :aria-describedby="
                            form.errors.comment
                                ? 'approval-comment-error'
                                : undefined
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
        </section>
    </section>
</template>
