<template>
    <h1 class="mb-4 text-3xl">Your Notifications</h1>

    <section v-if="notifications.data.length" class="text-foreground">
        <div
            v-for="notification in notifications.data"
            :key="notification.id"
            class="flex items-center justify-between border-b border-border py-4"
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
                        class="text-primary underline underline-offset-2 hover:text-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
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
