<template>
    <header class="border-b border-gray-700 bg-blue-700 w-full">
        <div class="container md:mx-auto">
            <nav class="flex flex-col md:grid md:grid-cols-3 p-4">
                <div
                    class="flex text-xl text-gray-200 font-bold text-center md:text-3xl items-center justify-center md:justify-start"
                >
                    <Link :href="route('main')">CarMarket</Link>
                </div>
                <div
                    class="flex text-sm font-medium md:justify-center justify-between items-center gap-2 md:flex-row md:text-lg"
                >
                    <Link :href="route('car.index')">Cars For Sale</Link>
                    <Link
                        v-if="user"
                        :href="route('seller.car.create')"
                        class="bg-purple-500 hover:bg-indigo-500 text-white font-medium p-2 rounded-md"
                        >Add New Car
                    </Link>
                </div>
                <div
                    v-if="user"
                    class="flex md:flex-row justify-between md:justify-end items-center gap-4"
                >
                    <Link
                        class="text-gray-500 relative pr-2 py-2 text-lg"
                        :href="route('notification.index')"
                    >
                        🔔
                        <div
                            v-if="notificationCount"
                            class="absolute right-0 top-0 w-5 h-5 bg-red-400 text-white font-medium border border-gray-900 rounded-full text-xs text-center"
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
                    class="flex items-center justify-end text-sm md:text-lg font-medium gap-2 md:justify-end"
                >
                    <Link :href="route('user-account.create')">Register</Link>/

                    <Link :href="route('login')">Sign-In</Link>
                </div>
            </nav>
        </div>
    </header>
    <main class="container mx-auto p-4 w-full">
        <div
            v-if="flashSuccess"
            class="mb-4 border rounded-md shadow-sm border-green-800 bg-green-900 text-white p-2"
        >
            {{ flashSuccess }}
        </div>
        <slot>Default</slot>
    </main>
</template>

<script setup>
import { Link, usePage } from "@inertiajs/vue3";
import { computed } from "vue";
import { route } from "ziggy-js";

const page = usePage();
const flashSuccess = computed(() => page.props.flash.success);
const user = computed(() => page.props.auth.user);
const notificationCount = computed(() =>
    Math.min(page.props.auth.user.notificationCount, 9),
);
</script>
