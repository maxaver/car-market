<template>
    <div class="pb-8">
        <Head title="Notifications" />
        <h1
            class="text-3xl font-bold tracking-tight text-foreground sm:text-4xl"
        >
            Notifications
        </h1>
        <p class="mt-2 text-foreground">
            Keep track of offers on your vehicles.
        </p>

        <ul v-if="notifications.data.length" class="mt-6 space-y-3">
            <li
                v-for="notification in notifications.data"
                :key="notification.id"
                class="rounded-xl border border-border bg-surface p-4 sm:p-5"
            >
                <div
                    class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between"
                >
                    <div class="min-w-0">
                        <p
                            :id="`notification-${notification.id}`"
                            tabindex="-1"
                            class="inline-block rounded-md px-2 py-1 text-sm font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                            :class="
                                notification.read_at
                                    ? 'bg-gray-100 text-foreground'
                                    : 'bg-blue-100 text-blue-900'
                            "
                        >
                            {{ notification.read_at ? 'Read' : 'Unread' }}
                        </p>
                        <h2
                            v-if="isOffer(notification)"
                            :id="`notification-title-${notification.id}`"
                            class="mt-2 text-lg font-semibold break-words text-foreground"
                        >
                            New offer:
                            <Price :price="notification.data.amount" />
                        </h2>
                        <time
                            v-if="formatDate(notification.created_at)"
                            :datetime="
                                formatDate(notification.created_at).datetime
                            "
                            class="mt-1 block text-sm text-foreground"
                            >{{
                                formatDate(notification.created_at).label
                            }}</time
                        >
                    </div>
                    <div class="flex flex-wrap items-center gap-x-5 gap-y-3">
                        <Link
                            v-if="isOffer(notification)"
                            :href="
                                route('seller.car.show', {
                                    car: notification.data.car_id,
                                })
                            "
                            :aria-label="`View vehicle offers for the ${formatPrice(notification.data.amount)} offer`"
                            class="inline-flex min-h-11 items-center rounded-sm text-primary underline underline-offset-2 hover:text-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                            >View vehicle offers</Link
                        >
                        <button
                            v-if="!notification.read_at"
                            type="button"
                            class="btn-outline min-h-11 px-4 text-sm font-semibold"
                            :disabled="!!pending[notification.id]"
                            :aria-label="
                                isOffer(notification)
                                    ? `Mark ${formatPrice(notification.data.amount)} offer notification as read`
                                    : 'Mark notification as read'
                            "
                            @click="markAsRead(notification.id, $event)"
                        >
                            {{
                                pending[notification.id]
                                    ? 'Marking as read…'
                                    : 'Mark as read'
                            }}
                        </button>
                    </div>
                </div>
                <p
                    v-if="pending[notification.id]"
                    role="status"
                    class="sr-only"
                >
                    {{
                        pending[notification.id] === 'queued'
                            ? 'Waiting to mark notification as read.'
                            : 'Marking notification as read.'
                    }}
                </p>
                <p
                    v-if="failures[notification.id]"
                    role="alert"
                    class="mt-3 text-sm text-red-700"
                >
                    {{ failures[notification.id] }}
                </p>
            </li>
        </ul>
        <div v-else class="mt-6">
            <EmptyState>No notifications yet.</EmptyState>
        </div>
        <div
            v-if="notifications.data.length && notifications.last_page > 1"
            class="mt-8 flex w-full justify-center"
        >
            <Pagination
                :links="notifications.links"
                label="Notification pagination"
            />
        </div>
    </div>
</template>

<script setup>
import Price from '@/components/Price.vue';
import EmptyState from '@/components/UI/EmptyState.vue';
import Pagination from '@/components/UI/Pagination.vue';
import { formatPrice } from '@/composables/formatPrice.js';
import { Head, Link, router } from '@inertiajs/vue3';
import { nextTick, onBeforeUnmount, reactive } from 'vue';
import { route } from 'ziggy-js';

defineProps({ notifications: { type: Object, required: true } });
const pending = reactive({});
const failures = reactive({});
const queue = [];
let active = false;
let disposed = false;
const dateFormatter = new Intl.DateTimeFormat('en-CA', {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
});
const isOffer = (notification) =>
    notification.type === 'App\\Notifications\\OfferMade';
const formatDate = (value) => {
    if (typeof value !== 'string' || !value.trim()) return null;
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return null;
    return { datetime: date.toISOString(), label: dateFormatter.format(date) };
};
const markAsRead = (id, event) => {
    if (pending[id]) return;
    delete failures[id];
    pending[id] = 'queued';
    queue.push({
        id,
        button: event.currentTarget,
        hadFocus: document.activeElement === event.currentTarget,
    });
    processQueue();
};
const processQueue = () => {
    if (disposed || active || !queue.length) return;
    const { id, button, hadFocus } = queue.shift();
    active = true;
    pending[id] = 'processing';
    let cancelled = false;
    router.put(
        route('notification.seen', { notification: id }),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: async () => {
                await nextTick();
                if (
                    !disposed &&
                    hadFocus &&
                    (document.activeElement === document.body ||
                        document.activeElement === button)
                ) {
                    document.getElementById(`notification-${id}`)?.focus();
                }
            },
            onError: () => {
                failures[id] =
                    'Could not mark this notification as read. Please try again.';
            },
            onHttpException: () => {
                failures[id] =
                    'Could not mark this notification as read. Please try again.';
                return false;
            },
            onNetworkError: () => {
                failures[id] =
                    'Unable to connect. Please check your connection and try again.';
                return false;
            },
            onCancel: () => {
                cancelled = true;
                failures[id] = 'The request was interrupted. Please try again.';
                for (const item of queue.splice(0)) {
                    delete pending[item.id];
                    failures[item.id] =
                        'The request was interrupted. Please try again.';
                }
            },
            onFinish: () => {
                delete pending[id];
                active = false;
                if (!cancelled && !disposed) setTimeout(processQueue, 0);
            },
        },
    );
};
onBeforeUnmount(() => {
    disposed = true;
    queue.length = 0;
});
</script>
