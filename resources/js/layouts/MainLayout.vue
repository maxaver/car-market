<template>
    <a
        href="#main-content"
        class="sr-only fixed top-2 left-2 z-50 rounded-md bg-surface px-4 py-2 font-semibold text-foreground shadow-md focus:not-sr-only focus:outline-2 focus:outline-offset-2 focus:outline-focus"
    >
        Skip to content
    </a>
    <header class="border-b border-border bg-surface text-foreground">
        <nav
            aria-label="Main navigation"
            class="mx-auto max-w-7xl px-4 lg:px-8"
        >
            <div
                class="flex min-h-16 flex-wrap items-center justify-between gap-x-4 gap-y-2 py-2 lg:py-0"
            >
                <Link
                    :href="route('main')"
                    class="shrink-0 rounded-md text-xl font-bold tracking-tight text-foreground focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-focus"
                >
                    Car <span class="text-primary">Market</span>
                </Link>

                <div class="hidden items-center gap-6 lg:flex">
                    <Link
                        :href="route('car.index')"
                        :aria-current="
                            isCurrent('car.index') ? 'page' : undefined
                        "
                        :class="
                            isCurrent('car.index')
                                ? 'text-primary underline underline-offset-4'
                                : 'text-foreground'
                        "
                        class="rounded-md py-2 text-sm font-semibold hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-focus"
                        >Cars For Sale</Link
                    >
                    <template v-if="user">
                        <Link
                            v-if="user.is_admin && user.email_verified_at"
                            :href="route('admin.cars.index')"
                            :aria-current="
                                isCurrent('admin.cars.*') ? 'page' : undefined
                            "
                            class="rounded-md px-3 py-3 text-sm font-semibold hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                            :class="
                                isCurrent('admin.cars.*')
                                    ? 'text-primary underline underline-offset-4'
                                    : 'text-foreground'
                            "
                            >Moderation</Link
                        >
                        <Link
                            :href="route('seller.car.create')"
                            :class="
                                isCurrent('seller.car.create')
                                    ? 'underline underline-offset-4'
                                    : ''
                            "
                            :aria-current="
                                isCurrent('seller.car.create')
                                    ? 'page'
                                    : undefined
                            "
                            class="rounded-md bg-primary px-4 py-2.5 text-sm font-semibold text-white hover:bg-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                            >Add New Car</Link
                        >
                        <Link
                            :href="route('notification.index')"
                            :aria-label="notificationLabel"
                            :class="
                                isCurrent('notification.index')
                                    ? 'bg-canvas text-primary'
                                    : ''
                            "
                            :aria-current="
                                isCurrent('notification.index')
                                    ? 'page'
                                    : undefined
                            "
                            class="relative rounded-md p-2 text-foreground hover:bg-canvas hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                        >
                            <svg
                                aria-hidden="true"
                                class="h-6 w-6"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                                stroke-width="1.8"
                            >
                                <path
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    d="M14.86 17.82a3 3 0 0 1-5.72 0M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9Z"
                                />
                            </svg>
                            <span
                                v-if="notificationCount"
                                aria-hidden="true"
                                class="absolute -top-1 -right-1 flex min-h-5 min-w-5 items-center justify-center rounded-full bg-primary px-1 text-xs font-bold text-white"
                                >{{ displayNotificationCount }}</span
                            >
                        </Link>
                        <Link
                            :href="route('seller.car.index')"
                            :aria-current="
                                isCurrent('seller.car.index')
                                    ? 'page'
                                    : undefined
                            "
                            :class="
                                isCurrent('seller.car.index')
                                    ? 'text-primary underline underline-offset-4'
                                    : 'text-foreground'
                            "
                            class="max-w-40 truncate rounded-md py-2 text-sm font-semibold hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-focus"
                            >{{ user.name }}</Link
                        >
                        <Link
                            :href="route('logout')"
                            method="delete"
                            as="button"
                            class="cursor-pointer rounded-md py-2 text-sm font-semibold text-foreground hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-focus"
                            >Logout</Link
                        >
                    </template>
                    <template v-else>
                        <Link
                            :href="route('user-account.create')"
                            :aria-current="
                                isCurrent('user-account.create')
                                    ? 'page'
                                    : undefined
                            "
                            :class="
                                isCurrent('user-account.create')
                                    ? 'text-primary underline underline-offset-4'
                                    : 'text-foreground'
                            "
                            class="rounded-md py-2 text-sm font-semibold hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-focus"
                            >Register</Link
                        >
                        <Link
                            :href="route('login')"
                            :aria-current="
                                isCurrent('login') ? 'page' : undefined
                            "
                            :class="
                                isCurrent('login')
                                    ? 'text-primary underline underline-offset-4'
                                    : 'text-foreground'
                            "
                            class="rounded-md py-2 text-sm font-semibold hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-focus"
                            >Sign-In</Link
                        >
                    </template>
                </div>

                <button
                    type="button"
                    :aria-expanded="menuOpen"
                    aria-controls="mobile-navigation"
                    class="ml-auto flex min-h-11 items-center gap-2 rounded-md px-2 text-sm font-semibold text-foreground hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus lg:hidden"
                    @click="menuOpen = !menuOpen"
                >
                    <span>{{ menuOpen ? 'Close' : 'Menu' }}</span>
                    <svg
                        aria-hidden="true"
                        class="h-5 w-5"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke="currentColor"
                        stroke-width="2"
                    >
                        <path
                            v-if="menuOpen"
                            stroke-linecap="round"
                            d="M6 6l12 12M18 6 6 18"
                        />
                        <path
                            v-else
                            stroke-linecap="round"
                            d="M4 7h16M4 12h16M4 17h16"
                        />
                    </svg>
                </button>
            </div>

            <div
                id="mobile-navigation"
                v-show="menuOpen"
                class="border-t border-border py-3 lg:hidden"
            >
                <div
                    class="flex flex-col items-start gap-1 text-sm font-semibold"
                >
                    <Link
                        :href="route('car.index')"
                        :aria-current="
                            isCurrent('car.index') ? 'page' : undefined
                        "
                        :class="
                            isCurrent('car.index')
                                ? 'text-primary underline underline-offset-4'
                                : 'text-foreground'
                        "
                        class="w-full rounded-md px-3 py-3 hover:bg-canvas hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                        >Cars For Sale</Link
                    >
                    <template v-if="user">
                        <Link
                            v-if="user.is_admin && user.email_verified_at"
                            :href="route('admin.cars.index')"
                            :aria-current="
                                isCurrent('admin.cars.*') ? 'page' : undefined
                            "
                            class="rounded-md px-3 py-3 text-sm font-semibold hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                            :class="
                                isCurrent('admin.cars.*')
                                    ? 'text-primary underline underline-offset-4'
                                    : 'text-foreground'
                            "
                            >Moderation</Link
                        >
                        <Link
                            :href="route('seller.car.create')"
                            :class="
                                isCurrent('seller.car.create')
                                    ? 'underline underline-offset-4'
                                    : ''
                            "
                            :aria-current="
                                isCurrent('seller.car.create')
                                    ? 'page'
                                    : undefined
                            "
                            class="my-1 rounded-md bg-primary px-4 py-3 text-white hover:bg-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                            >Add New Car</Link
                        >
                        <Link
                            :href="route('notification.index')"
                            :aria-label="notificationLabel"
                            :aria-current="
                                isCurrent('notification.index')
                                    ? 'page'
                                    : undefined
                            "
                            :class="
                                isCurrent('notification.index')
                                    ? 'text-primary underline underline-offset-4'
                                    : 'text-foreground'
                            "
                            class="w-full rounded-md px-3 py-3 hover:bg-canvas hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                            >Notifications
                            <span
                                v-if="notificationCount"
                                aria-hidden="true"
                                class="ml-1 rounded-full bg-primary px-2 py-0.5 text-xs text-white"
                                >{{ displayNotificationCount }}</span
                            ></Link
                        >
                        <Link
                            :href="route('seller.car.index')"
                            :aria-current="
                                isCurrent('seller.car.index')
                                    ? 'page'
                                    : undefined
                            "
                            :class="
                                isCurrent('seller.car.index')
                                    ? 'text-primary underline underline-offset-4'
                                    : 'text-foreground'
                            "
                            class="w-full rounded-md px-3 py-3 break-words hover:bg-canvas hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                            >{{ user.name }}</Link
                        >
                        <Link
                            :href="route('logout')"
                            method="delete"
                            as="button"
                            class="w-full cursor-pointer rounded-md px-3 py-3 text-left text-foreground hover:bg-canvas hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                            >Logout</Link
                        >
                    </template>
                    <template v-else>
                        <Link
                            :href="route('user-account.create')"
                            :aria-current="
                                isCurrent('user-account.create')
                                    ? 'page'
                                    : undefined
                            "
                            :class="
                                isCurrent('user-account.create')
                                    ? 'text-primary underline underline-offset-4'
                                    : 'text-foreground'
                            "
                            class="w-full rounded-md px-3 py-3 hover:bg-canvas hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                            >Register</Link
                        >
                        <Link
                            :href="route('login')"
                            :aria-current="
                                isCurrent('login') ? 'page' : undefined
                            "
                            :class="
                                isCurrent('login')
                                    ? 'text-primary underline underline-offset-4'
                                    : 'text-foreground'
                            "
                            class="w-full rounded-md px-3 py-3 hover:bg-canvas hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                            >Sign-In</Link
                        >
                    </template>
                </div>
            </div>
        </nav>
    </header>
    <main
        id="main-content"
        ref="mainContent"
        tabindex="-1"
        class="container mx-auto w-full p-4"
    >
        <div
            v-if="flashSuccess"
            role="status"
            class="mb-4 rounded-md border border-green-800 bg-green-900 p-2 text-white shadow-sm"
        >
            {{ flashSuccess }}
        </div>
        <slot>Default</slot>
    </main>
</template>

<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { isPageNavigation } from '@/lib/navigationFocus.js';
import { route } from 'ziggy-js';

const page = usePage();
const flashSuccess = computed(() => page.props.flash.success);
const user = computed(() => page.props.auth.user);
const notificationCount = computed(() => user.value?.notificationCount ?? 0);
const displayNotificationCount = computed(() =>
    notificationCount.value > 9 ? '9+' : notificationCount.value,
);
const notificationLabel = computed(
    () => `Notifications, ${notificationCount.value} unread`,
);
const menuOpen = ref(false);
const mainContent = ref(null);
const isCurrent = (name) => route().current(name);

const visits = new Map();
let removeNavigationListeners = [];
onMounted(() => {
    removeNavigationListeners = [
        router.on('start', ({ detail: { visit } }) => {
            visits.set(visit.id, {
                visit,
                origin: { component: page.component, url: page.url },
            });
        }),
        router.on('success', ({ detail: { page: destination, visitId } }) => {
            const started = visits.get(visitId);
            if (
                !started ||
                !isPageNavigation(started.visit, started.origin, destination)
            )
                return;

            nextTick(() => {
                const active = document.activeElement;
                if (
                    page.component === destination.component &&
                    page.url === destination.url &&
                    document.hasFocus() &&
                    (active === document.body ||
                        active === document.documentElement ||
                        (active && active.getClientRects().length === 0))
                ) {
                    mainContent.value?.focus({ preventScroll: true });
                }
            });
        }),
        router.on('finish', ({ detail: { visit } }) => {
            visits.delete(visit.id);
        }),
    ];
});
onUnmounted(() => {
    removeNavigationListeners.forEach((remove) => remove());
    visits.clear();
});

watch(
    () => page.url,
    () => {
        menuOpen.value = false;
    },
);
</script>
