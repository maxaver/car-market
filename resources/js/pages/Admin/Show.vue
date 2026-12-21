<template>
    <div class="mx-auto max-w-6xl text-foreground">
        <Head title="Review vehicle" />
        <Link
            :href="route('admin.cars.index', { filter })"
            class="rounded text-primary underline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-focus"
            >← Moderation dashboard</Link
        >
        <h1
            ref="heading"
            tabindex="-1"
            class="mt-5 text-3xl font-semibold break-words"
        >
            {{ car.year }} {{ car.brand }} {{ car.model }}
        </h1>
        <div
            v-if="message"
            ref="alert"
            role="alert"
            tabindex="-1"
            class="mt-4 rounded-lg border border-red-700 bg-red-50 p-4 text-red-800"
        >
            <p>{{ message }}</p>
            <button
                v-if="needsRefresh"
                type="button"
                :disabled="refreshing"
                class="mt-2 min-h-11 underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                @click="refresh"
            >
                {{ refreshing ? 'Refreshing…' : 'Reload vehicle details' }}
            </button>
        </div>
        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <VehicleGallery :car="car" />
            <section
                aria-labelledby="details-heading"
                class="rounded-xl border border-border bg-surface p-5"
            >
                <h2 id="details-heading" class="text-xl font-semibold">
                    Vehicle details
                </h2>
                <dl class="mt-4 space-y-3">
                    <div>
                        <dt class="font-semibold">Type</dt>
                        <dd class="capitalize">{{ car.type }}</dd>
                    </div>
                    <div>
                        <dt class="font-semibold">Price</dt>
                        <dd><Price :price="car.price" /></dd>
                    </div>
                    <div>
                        <dt class="font-semibold">Seller</dt>
                        <dd>{{ car.owner?.name }} (ID {{ car.by_user_id }})</dd>
                    </div>
                    <div>
                        <dt class="font-semibold">Moderation status</dt>
                        <dd class="capitalize">{{ car.moderation_status }}</dd>
                    </div>
                    <div>
                        <dt class="font-semibold">Availability</dt>
                        <dd>
                            {{ car.deleted_at ? 'Deleted' : 'Not deleted'
                            }}<span v-if="car.sold_at"> · Sold</span>
                        </dd>
                    </div>
                    <div>
                        <dt class="font-semibold">Submitted</dt>
                        <dd>{{ date(car.created_at) }}</dd>
                    </div>
                    <div>
                        <dt class="font-semibold">Updated</dt>
                        <dd>{{ date(car.updated_at) }}</dd>
                    </div>
                </dl>
                <div class="mt-6 flex flex-wrap gap-3">
                    <button
                        v-if="
                            !car.deleted_at &&
                            !car.sold_at &&
                            car.moderation_status === 'pending'
                        "
                        :disabled="busy || needsRefresh"
                        class="btn-primary min-h-11 px-4"
                        @click="open('approve')"
                    >
                        Approve
                    </button>
                    <button
                        v-if="!car.deleted_at"
                        :disabled="busy || needsRefresh"
                        class="btn-outline min-h-11 border-red-700 px-4 text-red-700"
                        @click="open('delete')"
                    >
                        Delete
                    </button>
                    <button
                        v-else
                        :disabled="busy || needsRefresh"
                        class="btn-outline min-h-11 px-4"
                        @click="open('restore')"
                    >
                        Restore
                    </button>
                </div>
            </section>
        </div>
        <ConfirmDialog
            ref="dialog"
            id="admin-action"
            :processing="busy"
            processing-text="Updating vehicle…"
            :confirm-text="labels[action]"
            @confirm="submit"
        >
            <template #title>{{ labels[action] }} vehicle?</template>
            <p v-if="action === 'approve'">
                Approval makes this eligible vehicle publicly visible.
            </p>
            <p v-else-if="action === 'delete'">
                The vehicle will be soft-deleted and removed from public
                availability where applicable.
            </p>
            <p v-else>
                Restoration returns the vehicle to Pending; it will not
                automatically be public.<span v-if="car.sold_at">
                    It will remain sold.</span
                >
            </p>
        </ConfirmDialog>
    </div>
</template>
<script setup>
import { nextTick, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Price from '@/components/Price.vue';
import VehicleGallery from '@/pages/Car/Show/Components/VehicleGallery.vue';
import ConfirmDialog from '@/pages/Seller/Components/ConfirmDialog.vue';
const props = defineProps({ car: Object, filter: String });
const labels = { approve: 'Approve', delete: 'Delete', restore: 'Restore' };
const action = ref('approve'),
    busy = ref(false),
    needsRefresh = ref(false),
    refreshing = ref(false),
    message = ref(''),
    dialog = ref(null),
    alert = ref(null),
    heading = ref(null);
const date = (value) => (value ? new Date(value).toLocaleString() : '—');
function open(value) {
    if (busy.value || needsRefresh.value) return;
    action.value = value;
    dialog.value.open();
}
function fail(text) {
    dialog.value.close();
    needsRefresh.value = true;
    message.value = text;
    nextTick(() => alert.value?.focus());
}
function submit() {
    if (busy.value || needsRefresh.value) return;
    busy.value = true;
    const selected = action.value;
    const url = route(
        selected === 'delete' ? 'admin.car.destroy' : `admin.car.${selected}`,
        {
            car: props.car.id,
        },
    );
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            dialog.value.close();
            message.value = '';
            nextTick(() => heading.value?.focus());
        },
        onError: () =>
            fail(
                'The action could not be completed. Reload vehicle details before trying again.',
            ),
        onHttpException: (response) => {
            fail(
                selected === 'approve' && response.status === 409
                    ? 'The vehicle has changed or is no longer eligible for approval. Reload its details and review it again.'
                    : 'The action could not be confirmed. Reload vehicle details before trying again.',
            );
            return false;
        },
        onNetworkError: () => {
            fail(
                'The request could not be confirmed. Reload vehicle details before trying again.',
            );
            return false;
        },
        onFinish: () => {
            busy.value = false;
        },
    };
    if (selected === 'delete') router.delete(url, options);
    else
        router.put(
            url,
            selected === 'approve'
                ? { revision: props.car.moderation_revision }
                : {},
            options,
        );
}
function refresh() {
    if (refreshing.value) return;
    refreshing.value = true;
    router.reload({
        onSuccess: () => {
            needsRefresh.value = false;
            message.value = '';
            nextTick(() => heading.value?.focus());
        },
        onHttpException: () => {
            message.value =
                'Could not reload vehicle details. Please try again.';
            return false;
        },
        onNetworkError: () => {
            message.value =
                'Could not reload vehicle details. Please try again.';
            return false;
        },
        onFinish: () => {
            refreshing.value = false;
        },
    });
}
</script>
