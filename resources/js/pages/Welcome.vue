<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import LanguageSwitcher from '@/components/LanguageSwitcher.vue';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/composables/useLocale';
import { dashboard, login } from '@/routes';
/* @chisel-registration */
import { register } from '@/routes';
/* @end-chisel-registration */

const { t } = useLocale();
</script>

<template>
    <Head :title="t('Welcome')" />

    <div class="mx-auto flex min-h-svh max-w-5xl flex-col px-6">
        <header class="flex items-center justify-between gap-4 py-6">
            <div class="flex items-center gap-2 font-semibold">
                <AppLogoIcon class="size-6 fill-current" aria-hidden="true" />
                ShiftFlow
            </div>
            <LanguageSwitcher />
        </header>

        <main class="my-auto grid max-w-xl gap-5 py-12">
            <h1 class="text-4xl font-semibold tracking-tight">ShiftFlow</h1>
            <p class="text-lg text-muted-foreground">
                {{ t('Track time off and manage your team’s availability.') }}
            </p>
            <div class="flex flex-wrap gap-3">
                <Button v-if="$page.props.auth.user" as-child>
                    <Link :href="dashboard()">{{ t('My workspace') }}</Link>
                </Button>
                <template v-else>
                    <Button as-child>
                        <Link :href="login()">{{ t('Log in') }}</Link>
                    </Button>
                    <!-- @chisel-registration -->
                    <Button as-child variant="outline">
                        <Link :href="register()">{{ t('Sign up') }}</Link>
                    </Button>
                    <!-- @end-chisel-registration -->
                </template>
            </div>
        </main>
    </div>
</template>
