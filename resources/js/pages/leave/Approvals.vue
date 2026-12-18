<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import { ChevronRight, ClipboardCheck } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import AdminPagination from '@/components/administration/AdminPagination.vue';
import ApprovalDecisionForm from '@/components/leave/ApprovalDecisionForm.vue';
import { Badge } from '@/components/ui/badge';
import { useLeaveFormat } from '@/composables/useLeaveFormat';
import { useLocale } from '@/composables/useLocale';
import { show } from '@/routes/leave-requests';
import { unitLabels } from '@/types/leave';
import type { LeaveRequestListItem, Paginated } from '@/types/leave';

type QueueRequest = LeaveRequestListItem & {
    approval_step: { id: number; position: number } | null;
    approval_steps_count: number;
};
const props = defineProps<{
    requests: Paginated<QueueRequest> & { current_page: number; total: number };
}>();
const { locale, t } = useLocale();
const { formatDate, formatAmount } = useLeaveFormat();
const selectedId = ref<number>();
const selected = computed(
    () =>
        props.requests.data.find(({ id }) => id === selectedId.value) ??
        props.requests.data[0],
);
watch(
    () => props.requests.current_page,
    () => {
        selectedId.value = undefined;
    },
);
usePoll(15000, { only: ['requests', 'unreadNotifications'] });

function dates(request: QueueRequest) {
    const start = formatDate(request.starts_on);
    return request.starts_on === request.ends_on
        ? start
        : `${start} – ${formatDate(request.ends_on)}`;
}
</script>

<template>
    <Head :title="t('Approvals')" />
    <section class="mx-auto grid w-full max-w-6xl gap-5 p-4 sm:p-6 lg:p-8">
        <header class="grid gap-1">
            <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">
                {{ t('Approvals') }}
            </h1>
            <p class="text-sm text-muted-foreground">
                {{ t('Review requests assigned to you.') }}
            </p>
        </header>
        <div
            v-if="selected"
            class="grid items-start gap-4 md:grid-cols-[minmax(0,0.8fr)_minmax(0,1.2fr)]"
        >
            <section class="grid gap-3 rounded-xl border bg-card p-4 sm:p-5">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="font-semibold">{{ t('Request queue') }}</h2>
                    <Badge variant="secondary">{{
                        requests.total.toLocaleString(locale)
                    }}</Badge>
                </div>
                <ul class="grid gap-2">
                    <li v-for="request in requests.data" :key="request.id">
                        <button
                            type="button"
                            :aria-pressed="request.id === selected.id"
                            class="flex w-full items-center justify-between gap-2 rounded-lg border p-3 text-left focus-visible:outline-ring"
                            :class="
                                request.id === selected.id
                                    ? 'border-primary/40 bg-accent'
                                    : 'hover:bg-muted/60'
                            "
                            @click="selectedId = request.id"
                        >
                            <span class="grid min-w-0 gap-1">
                                <span
                                    class="text-sm font-semibold wrap-anywhere"
                                    >{{ request.employee?.user.name }}</span
                                >
                                <span
                                    class="text-xs wrap-anywhere text-muted-foreground"
                                >
                                    {{ request.leave_type.name }} ·
                                    {{ dates(request) }}
                                </span>
                            </span>
                            <ChevronRight
                                class="size-4 shrink-0 text-muted-foreground"
                                aria-hidden="true"
                            />
                        </button>
                    </li>
                </ul>
                <AdminPagination
                    :pages="requests"
                    :label="t('Request list pages')"
                />
            </section>

            <section class="grid gap-4 rounded-xl border bg-card p-4 sm:p-5">
                <div class="grid gap-1">
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <h2 class="text-lg font-semibold wrap-anywhere">
                            {{ selected.employee?.user.name }}
                        </h2>
                        <Badge
                            v-if="selected.approval_step"
                            class="bg-amber-100 text-amber-900 dark:bg-amber-950 dark:text-amber-200"
                            >{{
                                t('Step :position of :total')
                                    .replace(
                                        ':position',
                                        selected.approval_step.position.toLocaleString(
                                            locale,
                                        ),
                                    )
                                    .replace(
                                        ':total',
                                        selected.approval_steps_count.toLocaleString(
                                            locale,
                                        ),
                                    )
                            }}</Badge
                        >
                    </div>
                    <p class="text-sm text-muted-foreground">
                        {{ selected.leave_type.name }}
                    </p>
                </div>
                <dl
                    class="grid gap-3 rounded-lg bg-muted/50 p-3 text-sm sm:grid-cols-2"
                >
                    <div>
                        <dt class="text-muted-foreground">{{ t('Dates') }}</dt>
                        <dd class="font-medium">{{ dates(selected) }}</dd>
                    </div>
                    <div>
                        <dt class="text-muted-foreground">
                            {{ t('Requested amount') }}
                        </dt>
                        <dd class="font-medium">
                            {{ formatAmount(selected.amount_hundredths) }} ·
                            {{ t(unitLabels[selected.unit]) }}
                        </dd>
                    </div>
                </dl>
                <Link
                    :href="show(selected.id)"
                    class="w-fit text-sm font-medium text-primary underline-offset-4 hover:underline"
                    >{{ t('View request details') }}</Link
                >
                <div v-if="selected.approval_step" class="border-t pt-4">
                    <ApprovalDecisionForm
                        :key="`${selected.id}-${selected.approval_step.id}`"
                        :request-id="selected.id"
                        :step-id="selected.approval_step.id"
                        return-to-queue
                    />
                </div>
            </section>
        </div>
        <div
            v-else
            class="grid justify-items-center gap-2 rounded-xl border bg-card p-8 text-center"
        >
            <ClipboardCheck class="size-5 text-primary" aria-hidden="true" />
            <p class="text-sm text-muted-foreground">
                {{ t('No requests are awaiting your decision.') }}
            </p>
        </div>
    </section>
</template>
