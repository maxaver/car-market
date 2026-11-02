<template>
    <header class="w-full border-b border-gray-700 bg-blue-700">
        <div class="container md:mx-auto">
            <nav class="flex flex-col p-4 md:grid md:grid-cols-3">
                <div
                    class="flex items-center justify-center text-center text-xl font-bold text-gray-200 md:justify-start md:text-3xl"
                >
                    <Link :href="route('main')">CarMarket</Link>
                </div>
                <div
                    class="flex items-center justify-between gap-2 text-sm font-medium md:flex-row md:justify-center md:text-lg"
                >
                    <Link :href="route('car.index')">Cars For Sale</Link>
                    <Link
                        v-if="user"
                        :href="route('seller.car.create')"
                        class="rounded-md bg-purple-500 p-2 font-medium text-white hover:bg-indigo-500"
                        >Add New Car
                    </Link>
                </div>
                <div
                    v-if="user"
                    class="flex items-center justify-between gap-4 md:flex-row md:justify-end"
                >
                    <Link
                        class="relative py-2 pr-2 text-lg text-gray-500"
                        :href="route('notification.index')"
                    >
                        🔔
                        <div
                            v-if="notificationCount"
                            class="absolute top-0 right-0 h-5 w-5 rounded-full border border-gray-900 bg-red-400 text-center text-xs font-medium text-white"
                        >
                            {{ notificationCount }}
                        </div>
                    </Link>
                    <Link
                        class="text-sm text-white"
                        :href="route('seller.car.index')"
                        >{{ user.name }}
                    </Link>
                    <Link
                        :href="route('logout')"
                        method="delete"
                        as="button"
                        class="cursor-pointer"
                    >
                        Logout
                    </Link>
                </div>
                <div
                    v-else
                    class="flex items-center justify-end gap-2 text-sm font-medium md:justify-end md:text-lg"
                >
                    <Link :href="route('user-account.create')">Register</Link>/

                    <Link :href="route('login')">Sign-In</Link>
                </div>
            </nav>
        </div>
    </header>
    <main class="container mx-auto w-full p-4">
        <div
            v-if="flashSuccess"
            class="mb-4 rounded-md border border-green-800 bg-green-900 p-2 text-white shadow-sm"
        >
            {{ flashSuccess }}
        </div>
        <slot>Default</slot>
    </main>
</template>

<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { route } from 'ziggy-js';

const page = usePage();
const flashSuccess = computed(() => page.props.flash.success);
const user = computed(() => page.props.auth.user);
const notificationCount = computed(() =>
    Math.min(page.props.auth.user.notificationCount, 9),
);
</script>
