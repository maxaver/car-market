<template>
    <div class="mx-auto max-w-7xl text-foreground">
        <Head title="Vehicle Offers" />
        <Link
            :href="route('seller.car.index')"
            class="inline-block rounded-md text-primary underline underline-offset-2 hover:text-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
            >← Your vehicles</Link
        >
        <h1
            ref="heading"
            tabindex="-1"
            class="mt-5 text-3xl font-semibold tracking-tight"
        >
            Offers
        </h1>
        <p class="mt-2">Review offers for your vehicle.</p>
        <section
            aria-labelledby="vehicle-heading"
            class="mt-6 rounded-xl border border-border bg-surface p-5"
        >
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0">
                    <h2
                        id="vehicle-heading"
                        class="text-xl font-semibold break-words"
                    >
                        {{ vehicleName }}
                    </h2>
                    <p class="mt-1 text-sm capitalize">{{ car.type }}</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <span
                            v-if="
                                !car.sold_at &&
                                !car.deleted_at &&
                                car.moderation_status === 'approved'
                            "
                            class="rounded-md bg-green-100 px-2 py-1 text-sm font-medium text-green-900"
                            >Active</span
                        ><span
                            v-if="car.sold_at"
                            class="rounded-md bg-slate-100 px-2 py-1 text-sm font-medium"
                            >Sold</span
                        ><span
                            v-if="car.deleted_at"
                            class="rounded-md bg-slate-100 px-2 py-1 text-sm font-medium"
                            >Deleted</span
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
                    </div>
                </div>
                <div>
                    <p class="text-sm">Asking price</p>
                    <Price
                        :price="car.price"
                        class="text-2xl font-bold break-all"
                    />
                </div>
            </div>
        </section>
        <div
            v-if="message"
            ref="messageElement"
            role="alert"
            tabindex="-1"
            class="mt-4 rounded-lg border border-red-700 bg-red-50 p-4 text-red-800"
        >
            <p>{{ message }}</p>
            <button
                v-if="conflict"
                type="button"
                class="mt-2 min-h-11 underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                @click="refresh"
            >
                Refresh offers
            </button>
        </div>
        <section aria-labelledby="offers-heading" class="mt-6">
            <h2 id="offers-heading" class="text-xl font-semibold">
                {{ car.offers.length }}
                {{ car.offers.length === 1 ? 'offer' : 'offers' }} total
            </h2>
            <div v-if="car.offers.length" class="mt-4 space-y-3">
                <Offer
                    v-for="offer in car.offers"
                    :key="offer.id"
                    :offer="offer"
                    :car-price="car.price"
                    :eligible="
                        canAcceptOffer(offer.presentation_status, needsRefresh)
                    "
                    @accept="openAccept"
                />
            </div>
            <div
                v-else
                class="mt-4 rounded-xl border border-border bg-surface p-6"
            >
                <h3 class="font-semibold">No offers yet</h3>
                <p class="mt-2">Offers for this vehicle will appear here.</p>
            </div>
        </section>
        <section
            v-if="car.deleted_at"
            id="images"
            aria-labelledby="images-heading"
            class="mt-6 rounded-xl border border-border bg-surface p-5"
        >
            <h2 id="images-heading" class="text-xl font-semibold">
                Vehicle images
            </h2>
            <p class="mt-2 text-sm">
                Images for deleted vehicles are read-only. Restore the listing
                to manage them.
            </p>
            <div
                v-if="car.images.length"
                class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3"
            >
                <VehicleImage
                    v-for="(image, index) in car.images"
                    :key="image.id"
                    :src="image.src"
                    :alt="`${vehicleName}, photo ${index + 1}`"
                />
            </div>
            <p v-else class="mt-3">No images available.</p>
        </section>
        <ConfirmDialog
            ref="dialog"
            id="accept-offer"
            :processing="processing"
            processing-text="Accepting offer…"
            confirm-text="Accept offer"
            @confirm="accept"
        >
            <template #title
                >Accept offer for
                {{
                    selectedOffer ? formatPrice(selectedOffer.amount) : ''
                }}?</template
            >
            <p>
                The vehicle will be marked sold and competing pending offers
                will be rejected.
            </p>
        </ConfirmDialog>
    </div>
</template>
<script setup>
import { computed, nextTick, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Price from '@/components/Price.vue';
import { formatPrice } from '@/composables/formatPrice.js';
import { canAcceptOffer } from '@/lib/offerPresentation.js';
import Offer from './Show/Components/Offer.vue';
import VehicleImage from './Components/VehicleImage.vue';
import ConfirmDialog from './Components/ConfirmDialog.vue';
const props = defineProps({ car: Object });
const vehicleName = computed(
    () => `${props.car.year} ${props.car.brand} ${props.car.model}`,
);
const dialog = ref(null),
    heading = ref(null),
    messageElement = ref(null),
    selectedOffer = ref(null),
    processing = ref(false),
    message = ref(''),
    conflict = ref(false),
    needsRefresh = ref(false);
function openAccept(offer) {
    if (needsRefresh.value) return;
    selectedOffer.value = offer;
    dialog.value.open();
}
function showError(text, isConflict = false) {
    dialog.value.close();
    conflict.value = isConflict;
    message.value = text;
    nextTick(() => messageElement.value?.focus());
}
function accept() {
    if (processing.value || needsRefresh.value) return;
    processing.value = true;
    message.value = '';
    conflict.value = false;
    router.put(
        route('seller.offer.accept', { offer: selectedOffer.value.id }),
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                dialog.value.close();
                nextTick(() => heading.value?.focus());
            },
            onHttpException: (response) => {
                if (response.status === 409) {
                    needsRefresh.value = true;
                    showError(
                        'The vehicle or offer has changed. Refresh the offers and review them again.',
                        true,
                    );
                    return false;
                }
                showError(
                    'The offer could not be accepted. Refresh the page and try again.',
                );
                return false;
            },
            onNetworkError: () => {
                needsRefresh.value = true;
                showError(
                    'The network request failed. Refresh the offers before trying again.',
                    true,
                );
                return false;
            },
            onFinish: () => {
                processing.value = false;
            },
        },
    );
}
function refresh() {
    router.reload({
        onSuccess: () => {
            message.value = '';
            conflict.value = false;
            needsRefresh.value = false;
            nextTick(() => heading.value?.focus());
        },
        onNetworkError: () => {
            showError(
                'The network request failed. Please try refreshing again.',
                true,
            );
            return false;
        },
    });
}
</script>
