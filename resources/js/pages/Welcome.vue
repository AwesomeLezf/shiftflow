<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowDown,
    ArrowRight,
    CalendarDays,
    ClipboardCheck,
    Code2,
    SlidersHorizontal,
} from '@lucide/vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import LanguageSwitcher from '@/components/LanguageSwitcher.vue';
import { Button } from '@/components/ui/button';
import WorkspacePreview from '@/components/welcome/WorkspacePreview.vue';
import { useLocale } from '@/composables/useLocale';
import { dashboard, home, login } from '@/routes';
/* @chisel-registration */
import { register } from '@/routes';
/* @end-chisel-registration */

const { t } = useLocale();
const repository = 'https://github.com/AwesomeLezf/shiftflow';
const summary =
    'Request leave, review approvals, and see who’s available with ShiftFlow.';

const features = [
    {
        title: 'Balances and requests',
        description:
            'Check your balance, preview the deduction, and track each request from submission to decision.',
        icon: CalendarDays,
    },
    {
        title: 'Approvals and availability',
        description:
            'Review assigned requests and check team availability in a shared calendar.',
        icon: ClipboardCheck,
    },
    {
        title: 'Leave administration',
        description:
            'Configure leave types, accrual policies, approval stages, and holiday calendars.',
        icon: SlidersHorizontal,
    },
];
</script>

<template>
    <Head :title="t('Leave management')">
        <meta head-key="description" name="description" :content="t(summary)" />
        <meta
            head-key="og:title"
            property="og:title"
            :content="'ShiftFlow · ' + t('Leave management')"
        />
        <meta
            head-key="og:description"
            property="og:description"
            :content="t(summary)"
        />
    </Head>

    <a
        href="#main-content"
        class="sr-only z-50 focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:rounded-md focus:bg-card focus:px-4 focus:py-2"
        >{{ t('Skip to content') }}</a
    >

    <div class="flex min-h-svh flex-col">
        <header class="border-b bg-card">
            <div
                class="mx-auto flex min-h-16 w-full max-w-7xl flex-wrap items-center justify-between gap-x-3 gap-y-2 px-4 py-2.5 sm:px-6 lg:px-10"
            >
                <a
                    :href="home().url"
                    class="inline-flex items-center gap-2 rounded-md text-lg font-semibold tracking-tight outline-none focus-visible:ring-2 focus-visible:ring-ring"
                >
                    <AppLogoIcon class="size-8" />
                    ShiftFlow
                </a>
                <nav
                    :aria-label="t('Main navigation')"
                    class="hidden items-center gap-6 sm:flex"
                >
                    <a
                        href="#demo"
                        class="rounded-sm text-sm font-medium text-muted-foreground hover:text-foreground focus-visible:outline-ring"
                    >
                        {{ t('Demo') }}
                    </a>
                    <a
                        href="#features"
                        class="rounded-sm text-sm font-medium text-muted-foreground hover:text-foreground focus-visible:outline-ring"
                    >
                        {{ t('Features') }}
                    </a>
                </nav>
                <div class="flex flex-wrap items-center gap-1.5 sm:gap-3">
                    <LanguageSwitcher />
                    <Button
                        v-if="$page.props.auth.user"
                        as-child
                        variant="outline"
                        size="sm"
                    >
                        <Link :href="dashboard()">{{ t('My workspace') }}</Link>
                    </Button>
                    <Button v-else as-child variant="outline" size="sm">
                        <Link :href="login()">{{ t('Log in') }}</Link>
                    </Button>
                </div>
            </div>
        </header>

        <main id="main-content" tabindex="-1" class="flex-1">
            <section
                class="mx-auto grid max-w-7xl items-center gap-8 px-4 py-10 sm:px-6 sm:py-14 lg:grid-cols-[minmax(0,0.93fr)_minmax(0,1.07fr)] lg:gap-9 lg:px-10 lg:py-[4.5rem]"
            >
                <div class="max-w-xl">
                    <p class="text-sm font-semibold text-primary">
                        {{ t('Open-source leave management') }}
                    </p>
                    <h1
                        class="mt-3 text-[clamp(2.85rem,7vw,5.25rem)] leading-[0.97] font-semibold tracking-[-0.06em]"
                    >
                        {{ t('Time off and') }}
                        <span class="block text-primary">{{
                            t('approvals')
                        }}</span>
                    </h1>
                    <p
                        class="mt-5 max-w-md text-base leading-relaxed text-muted-foreground sm:text-lg"
                    >
                        {{ t(summary) }}
                    </p>
                    <div
                        class="mt-6 flex flex-wrap items-center gap-2.5 sm:mt-8"
                    >
                        <Button as-child size="lg" class="h-11 px-4">
                            <a href="#demo">
                                {{ t('Explore the demo') }}
                                <ArrowDown aria-hidden="true" />
                            </a>
                        </Button>
                        <Button
                            as-child
                            size="lg"
                            variant="outline"
                            class="h-11 bg-card px-4"
                        >
                            <a
                                :href="repository"
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                <Code2 aria-hidden="true" />
                                {{ t('View source') }}
                            </a>
                        </Button>
                    </div>
                </div>

                <div
                    id="demo"
                    tabindex="-1"
                    class="min-w-0 scroll-mt-5 rounded-xl focus-visible:outline-ring"
                >
                    <WorkspacePreview />
                </div>
            </section>

            <section
                id="features"
                aria-labelledby="features-heading"
                class="scroll-mt-5 border-y bg-card"
            >
                <div
                    class="mx-auto w-full max-w-7xl px-4 py-9 sm:px-6 sm:py-11 lg:px-10"
                >
                    <h2
                        id="features-heading"
                        class="text-2xl font-semibold tracking-tight sm:text-3xl"
                    >
                        {{ t('From request to decision') }}
                    </h2>
                    <div class="mt-4 grid gap-3 md:grid-cols-3 md:gap-4">
                        <article
                            v-for="feature in features"
                            :key="feature.title"
                            class="grid content-start gap-3 rounded-xl border bg-background p-4 sm:p-5"
                        >
                            <div
                                class="grid size-9 place-items-center rounded-lg bg-accent text-accent-foreground"
                            >
                                <component
                                    :is="feature.icon"
                                    class="size-[1.125rem]"
                                    aria-hidden="true"
                                />
                            </div>
                            <div class="grid gap-1">
                                <h3 class="font-semibold">
                                    {{ t(feature.title) }}
                                </h3>
                                <p
                                    class="text-sm leading-relaxed text-muted-foreground"
                                >
                                    {{ t(feature.description) }}
                                </p>
                            </div>
                        </article>
                    </div>
                </div>
            </section>
        </main>

        <footer
            class="mx-auto flex w-full max-w-7xl flex-wrap items-center justify-between gap-3 px-4 py-5 text-sm sm:px-6 lg:px-10"
        >
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span class="font-semibold">ShiftFlow</span>
                <span class="text-muted-foreground"
                    >Laravel · Vue · PostgreSQL</span
                >
            </div>
            <!-- @chisel-registration -->
            <Link
                v-if="!$page.props.auth.user"
                :href="register()"
                class="inline-flex items-center gap-1 rounded-sm font-medium text-primary underline-offset-4 hover:underline focus-visible:outline-ring"
            >
                {{ t('Sign up') }}
                <ArrowRight class="size-3.5" aria-hidden="true" />
            </Link>
            <!-- @end-chisel-registration -->
        </footer>
    </div>
</template>
