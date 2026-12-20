<template>
    <div class="mx-auto max-w-7xl text-foreground">
        <Head title="My Vehicles" />
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h1
                    ref="heading"
                    tabindex="-1"
                    class="text-3xl font-semibold tracking-tight"
                >
                    Your vehicles
                </h1>
                <p class="mt-2">
                    Manage your listings, offers and vehicle details.
                </p>
            </div>
            <Link
                :href="route('seller.car.create')"
                class="btn-primary inline-flex min-h-11 w-full items-center justify-center px-4 sm:w-auto"
                >Add vehicle</Link
            >
        </div>
        <SellerFilters :filters="filters" @updating="filtersPending = $event" />
        <p v-if="filtersPending" class="mt-6 text-sm" role="status">
            Updating vehicles…
        </p>
        <p v-else class="mt-6 text-sm" role="status">
            {{
                cars.total && cars.data.length
                    ? `Showing ${cars.from}–${cars.to} of ${cars.total} vehicles`
                    : cars.total
                      ? `No vehicles on this page; ${cars.total} total`
                      : 'No vehicles to show'
            }}
        </p>
        <p v-if="restoring" role="status" class="mt-4">Restoring listing…</p>
        <div
            v-if="actionError"
            ref="errorMessage"
            tabindex="-1"
            role="alert"
            class="mt-4 rounded-lg border border-red-700 bg-red-50 p-4 text-red-800"
        >
            {{ actionError }}
        </div>
        <div v-if="!filtersPending && cars.data.length" class="mt-4 space-y-3">
            <article
                v-for="car in cars.data"
                :key="car.id"
                class="@container rounded-xl border border-border bg-surface p-4"
            >
                <div
                    class="grid grid-cols-1 items-start gap-4 @min-[18rem]:grid-cols-[6rem_minmax(0,1fr)] @min-[32rem]:grid-cols-[9rem_minmax(0,1fr)] @min-[70rem]:grid-cols-[9rem_minmax(0,1fr)_minmax(0,32rem)]"
                >
                    <VehicleImage
                        :src="car.representative_image?.src"
                        class="w-full self-start"
                    />
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold break-words">
                            {{ name(car) }}
                        </h2>
                        <div
                            class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-2"
                        >
                            <span
                                v-if="
                                    !car.sold_at &&
                                    !car.deleted_at &&
                                    car.moderation_status === 'approved'
                                "
                                class="rounded-md bg-green-100 px-2 py-1 text-sm font-medium text-green-900"
                                >Active</span
                            >
                            <span
                                v-if="
                                    !car.sold_at &&
                                    !car.deleted_at &&
                                    car.moderation_status !== 'approved'
                                "
                                class="rounded-md bg-slate-100 px-2 py-1 text-sm font-medium capitalize"
                                >{{ car.moderation_status }}</span
                            >
                            <span
                                v-if="car.sold_at"
                                class="rounded-md bg-slate-100 px-2 py-1 text-sm font-medium"
                                >Sold</span
                            >
                            <span
                                v-if="car.deleted_at"
                                class="rounded-md bg-slate-100 px-2 py-1 text-sm font-medium"
                                >Deleted</span
                            >
                            <Price
                                :price="car.price"
                                class="text-xl font-bold break-all"
                            />
                            <span class="text-sm"
                                >{{ car.actionable_offers_count }}
                                {{
                                    car.actionable_offers_count === 1
                                        ? 'actionable offer'
                                        : 'actionable offers'
                                }}; {{ car.suspended_offers_count }} suspended;
                                {{ car.offers_count }} total</span
                            >
                            <span class="text-sm"
                                >{{ car.images_count }}
                                {{
                                    car.images_count === 1 ? 'image' : 'images'
                                }}</span
                            >
                        </div>
                    </div>
                    <div
                        class="flex min-w-0 flex-wrap gap-2 @min-[18rem]:col-span-2 @min-[70rem]:col-span-1 @min-[70rem]:justify-end @min-[70rem]:self-center"
                    >
                        <Link
                            :href="route('seller.car.show', { car: car.id })"
                            :aria-label="`${car.sold_at ? 'View offer history' : 'View offers'} for ${name(car)}`"
                            class="btn-primary inline-flex min-h-11 items-center px-3"
                            >{{
                                car.sold_at
                                    ? 'View offer history'
                                    : 'View offers'
                            }}</Link
                        >
                        <a
                            v-if="
                                !car.sold_at &&
                                !car.deleted_at &&
                                car.moderation_status === 'approved'
                            "
                            :href="route('car.show', { car: car.id })"
                            target="_blank"
                            rel="noopener"
                            :aria-label="`Preview ${name(car)} (opens in a new tab)`"
                            class="btn-outline inline-flex min-h-11 items-center px-3"
                            >Preview
                            <span class="sr-only">(opens in a new tab)</span></a
                        >
                        <Link
                            v-if="!car.sold_at && !car.deleted_at"
                            :href="route('seller.car.edit', { car: car.id })"
                            :aria-label="`Edit ${name(car)}`"
                            class="btn-outline inline-flex min-h-11 items-center px-3"
                            >Edit</Link
                        >
                        <Link
                            :href="car.images_url"
                            :aria-label="`${car.deleted_at ? 'View images' : 'Manage images'} for ${name(car)}`"
                            class="btn-outline inline-flex min-h-11 items-center px-3"
                            >{{
                                car.deleted_at ? 'View images' : 'Images'
                            }}</Link
                        >
                        <button
                            v-if="!car.deleted_at"
                            type="button"
                            :aria-label="`Delete ${name(car)}`"
                            class="btn-outline min-h-11 border-red-700 px-3 text-red-700 hover:bg-red-50"
                            @click="openDelete(car)"
                        >
                            Delete
                        </button>
                        <button
                            v-else-if="car.deletion_origin === 'seller'"
                            type="button"
                            :disabled="restoring"
                            :aria-label="`Restore ${name(car)}`"
                            class="btn-outline min-h-11 px-3"
                            @click="restore(car)"
                        >
                            Restore
                        </button>
                    </div>
                </div>
            </article>
        </div>
        <div
            v-else-if="!filtersPending"
            class="mt-4 rounded-xl border border-border bg-surface p-6"
        >
            <h2 class="text-xl font-semibold">No vehicles to show</h2>
            <p class="mt-2">
                {{
                    cars.total
                        ? 'There are no vehicles on this page.'
                        : 'Add a vehicle to get started, or select Include deleted to also show deleted listings.'
                }}
            </p>
            <div class="mt-4 flex flex-wrap gap-3">
                <Link
                    v-if="cars.current_page > 1"
                    :href="cars.first_page_url"
                    class="btn-outline inline-flex min-h-11 items-center"
                    >Return to first page</Link
                ><Link
                    :href="route('seller.car.create')"
                    class="btn-primary inline-flex min-h-11 items-center"
                    >Add vehicle</Link
                >
            </div>
        </div>
        <nav
            v-if="!filtersPending && cars.data.length && cars.last_page > 1"
            aria-label="Vehicle pagination"
            class="mt-6 flex flex-wrap justify-center gap-2"
        >
            <template v-for="(link, index) in cars.links" :key="index">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    :aria-label="pageLabel(link, index)"
                    :aria-current="link.active ? 'page' : undefined"
                    :class="
                        link.active
                            ? 'bg-primary text-white'
                            : 'border border-muted bg-surface'
                    "
                    class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-md px-3 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                    >{{ pageText(link, index) }}</Link
                >
                <span
                    v-else
                    :aria-label="pageLabel(link, index)"
                    class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-md border border-border px-3 text-muted"
                    >{{ pageText(link, index) }}</span
                >
            </template>
        </nav>
        <ConfirmDialog
            ref="deleteDialog"
            id="delete-listing"
            :processing="deleting"
            processing-text="Deleting listing…"
            confirm-text="Delete listing"
            @confirm="deleteCar"
        >
            <template #title
                >Delete
                {{ selectedCar ? name(selectedCar) : 'listing' }}?</template
            >
            <p>
                This removes the listing from the public marketplace if it is
                currently visible. You can restore it later<span
                    v-if="selectedCar?.sold_at"
                    >; it will remain sold</span
                >.
            </p>
        </ConfirmDialog>
    </div>
</template>
<script setup>
import { ref, nextTick } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Price from '@/components/Price.vue';
import SellerFilters from './Index/Components/SellerFilters.vue';
import VehicleImage from './Components/VehicleImage.vue';
import ConfirmDialog from './Components/ConfirmDialog.vue';
const props = defineProps({ cars: Object, filters: Object });
const filtersPending = ref(false);
const heading = ref(null),
    errorMessage = ref(null),
    deleteDialog = ref(null),
    selectedCar = ref(null),
    deleting = ref(false),
    restoring = ref(false),
    actionError = ref('');
const name = (car) => `${car.year} ${car.brand} ${car.model}`;
const pageText = (link, index) =>
    index === 0
        ? 'Previous'
        : index === props.cars.links.length - 1
          ? 'Next'
          : link.label;
const pageLabel = (link, index) =>
    index === 0
        ? 'Previous page'
        : index === props.cars.links.length - 1
          ? 'Next page'
          : link.label === '...'
            ? 'More pages'
            : `Page ${link.label}`;
function openDelete(car) {
    selectedCar.value = car;
    deleteDialog.value.open();
}
function fail(message) {
    actionError.value = message;
    nextTick(() => errorMessage.value?.focus());
}
function deleteCar() {
    if (deleting.value) return;
    deleting.value = true;
    actionError.value = '';
    router.delete(route('seller.car.destroy', { car: selectedCar.value.id }), {
        preserveScroll: true,
        onSuccess: () => {
            deleteDialog.value.close();
            nextTick(() => heading.value?.focus());
        },
        onHttpException: () => {
            deleteDialog.value.close();
            fail('The listing could not be deleted. Refresh and try again.');
            return false;
        },
        onNetworkError: () => {
            deleteDialog.value.close();
            fail(
                'The network request failed. Refresh the page before trying again.',
            );
            return false;
        },
        onFinish: () => {
            deleting.value = false;
        },
    });
}
function restore(car) {
    if (restoring.value) return;
    restoring.value = true;
    actionError.value = '';
    router.put(
        route('seller.car.restore', { car: car.id }),
        {},
        {
            preserveScroll: true,
            onSuccess: () => nextTick(() => heading.value?.focus()),
            onHttpException: () => {
                fail(
                    'The listing could not be restored. Refresh and try again.',
                );
                return false;
            },
            onNetworkError: () => {
                fail(
                    'The network request failed. Refresh the page before trying again.',
                );
                return false;
            },
            onFinish: () => {
                restoring.value = false;
            },
        },
    );
}
</script>
