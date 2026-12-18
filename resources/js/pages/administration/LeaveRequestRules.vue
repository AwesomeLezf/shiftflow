<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import AdminField from '@/components/administration/AdminField.vue';
import AdminSection from '@/components/administration/AdminSection.vue';
import AdminSelect from '@/components/administration/AdminSelect.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useLocale } from '@/composables/useLocale';
import { index, update } from '@/routes/administration/leave-request-rules';
import type { NamedEntry } from '@/types/administration';
import type { RequestReasonMode } from '@/types/leave';

type Rule = { key: string; label: string; bounds: [number, number] | null };
type Mode = 'off' | 'warn' | 'block';
type Settings = {
    request_rules: Record<string, { mode: Mode; value?: number | string }>;
    request_reason_mode: RequestReasonMode;
    share_request_reason: boolean;
    allow_request_attachments: boolean;
};

const props = defineProps<{
    leaveTypes: NamedEntry[];
    selected:
        | (NamedEntry &
              Omit<Settings, 'request_rules'> & {
                  request_rules: Settings['request_rules'] | null;
              })
        | null;
    rules: Rule[];
}>();
const { t } = useLocale();

function settings(): Settings {
    return {
        request_rules: Object.fromEntries(
            props.rules.map(({ key, bounds }) => [
                key,
                {
                    mode: props.selected?.request_rules?.[key]?.mode ?? 'off',
                    value:
                        props.selected?.request_rules?.[key]?.value ??
                        bounds?.[0],
                },
            ]),
        ),
        request_reason_mode: props.selected?.request_reason_mode ?? 'hidden',
        share_request_reason: props.selected?.share_request_reason ?? false,
        allow_request_attachments:
            props.selected?.allow_request_attachments ?? false,
    };
}

const form = useForm(settings());

watch(
    () => props.selected,
    () => form.defaults(settings()).resetAndClearErrors(),
);

function chooseType(type: number | string | null) {
    if (typeof type === 'number') {
        router.get(index({ query: { type } }).url);
    }
}

function save() {
    if (props.selected) {
        form.patch(update(props.selected.id).url, { preserveScroll: true });
    }
}
</script>

<template>
    <AdminSection
        :title="t('Request rules')"
        section="leave"
        leave-section="rules"
    >
        <p v-if="!selected" class="text-sm text-muted-foreground">
            {{ t('No leave types yet.') }}
        </p>
        <template v-else>
            <AdminField
                id="rules-leave-type"
                class="max-w-sm"
                :label="t('Leave type')"
            >
                <AdminSelect
                    id="rules-leave-type"
                    :model-value="selected.id"
                    @update:model-value="chooseType"
                >
                    <option
                        v-for="type in leaveTypes"
                        :key="type.id"
                        :value="type.id"
                    >
                        {{ type.name }}
                    </option>
                </AdminSelect>
            </AdminField>
            <form class="grid max-w-3xl gap-5" @submit.prevent="save">
                <div class="grid gap-3 rounded-xl border bg-card p-4">
                    <div
                        v-for="rule in rules"
                        :key="rule.key"
                        class="grid items-start gap-2 border-b pb-3 last:border-b-0 last:pb-0 sm:grid-cols-[1fr_9rem_7rem]"
                    >
                        <label
                            :for="'mode-' + rule.key"
                            class="self-center text-sm font-medium"
                            >{{ rule.label }}</label
                        >
                        <div>
                            <AdminSelect
                                :id="'mode-' + rule.key"
                                v-model="form.request_rules[rule.key].mode"
                            >
                                <option value="off">{{ t('Off') }}</option>
                                <option value="warn">{{ t('Warn') }}</option>
                                <option value="block">{{ t('Block') }}</option>
                            </AdminSelect>
                            <InputError
                                :message="
                                    form.errors[
                                        `request_rules.${rule.key}.mode`
                                    ]
                                "
                            />
                        </div>
                        <div
                            v-if="
                                rule.bounds &&
                                form.request_rules[rule.key].mode !== 'off'
                            "
                        >
                            <Input
                                :id="'value-' + rule.key"
                                v-model.number="
                                    form.request_rules[rule.key].value
                                "
                                :aria-label="rule.label + ' · ' + t('Limit')"
                                type="number"
                                step="1"
                                :min="rule.bounds[0]"
                                :max="rule.bounds[1]"
                                required
                            />
                            <InputError
                                :message="
                                    form.errors[
                                        `request_rules.${rule.key}.value`
                                    ]
                                "
                            />
                        </div>
                    </div>
                    <InputError :message="form.errors.request_rules" />
                </div>
                <section class="grid gap-4 rounded-xl border bg-card p-4">
                    <h2 class="font-semibold">{{ t('Request fields') }}</h2>
                    <AdminField
                        id="rules-reason"
                        class="max-w-sm"
                        :label="t('Reason')"
                        :error="form.errors.request_reason_mode"
                    >
                        <AdminSelect
                            id="rules-reason"
                            v-model="form.request_reason_mode"
                        >
                            <option value="hidden">{{ t('Hidden') }}</option>
                            <option value="optional">
                                {{ t('Optional') }}
                            </option>
                            <option value="required">
                                {{ t('Required') }}
                            </option>
                        </AdminSelect>
                    </AdminField>
                    <label
                        v-if="form.request_reason_mode !== 'hidden'"
                        class="flex items-center gap-2 text-sm"
                    >
                        <input
                            v-model="form.share_request_reason"
                            type="checkbox"
                        />
                        {{ t('Share the reason with assigned approvers') }}
                    </label>
                    <label class="flex items-center gap-2 text-sm">
                        <input
                            v-model="form.allow_request_attachments"
                            type="checkbox"
                        />
                        {{ t('Allow private attachments') }}
                    </label>
                    <InputError
                        :message="
                            form.errors.share_request_reason ??
                            form.errors.allow_request_attachments
                        "
                    />
                </section>
                <Button
                    class="w-fit"
                    type="submit"
                    :disabled="form.processing"
                    >{{ t('Save changes') }}</Button
                >
            </form>
        </template>
    </AdminSection>
</template>
