<template>
    <h1 class="mb-4 text-3xl">Your Notifications</h1>

    <section
        v-if="notifications.data.length"
        class="text-gray-700 dark:text-gray-400"
    >
        <div
            v-for="notification in notifications.data"
            :key="notification.id"
            class="flex items-center justify-between border-b border-gray-200 py-4 dark:border-gray-800"
        >
            <div>
                <span
                    v-if="notification.type === 'App\\Notifications\\OfferMade'"
                >
                    Offer <Price :price="notification.data.amount" /> for
                    <Link
                        :href="
                            route('seller.car.show', {
                                car: notification.data.car_id,
                            })
                        "
                        class="text-indigo-600 dark:text-indigo-400"
                        >car</Link
                    >
                    was made
                </span>
            </div>
            <div>
                <Link
                    v-if="!notification.read_at"
                    :href="
                        route('notification.seen', {
                            notification: notification.id,
                        })
                    "
                    as="button"
                    method="put"
                    class="btn-outline text-xs font-medium uppercase"
                >
                    Mark as read
                </Link>
            </div>
        </div>
    </section>

    <EmptyState v-else>No notifications yet!</EmptyState>

    <section
        v-if="notifications.data.length"
        class="mt-8 mb-8 flex w-full justify-center"
    >
        <Pagination :links="notifications.links" />
    </section>
</template>

<script setup>
import Price from '@/components/Price.vue';
import EmptyState from '@/components/UI/EmptyState.vue';
import Pagination from '@/components/UI/Pagination.vue';
import { Link } from '@inertiajs/vue3';

defineProps({
    notifications: Object,
});
</script>
