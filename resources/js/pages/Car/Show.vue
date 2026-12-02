<template>
    <div class="mx-auto max-w-7xl pb-10">
        <Head :title="`${car.year} ${car.brand} ${car.model}`" />
        <Link
            :href="route('car.index')"
            class="inline-flex min-h-11 items-center gap-2 text-primary underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
            >← Back to vehicles</Link
        >
        <h1
            class="mt-3 text-3xl leading-tight font-bold break-words text-foreground sm:text-4xl"
        >
            {{ car.year }} {{ car.brand }} {{ car.model }}
        </h1>
        <p class="mt-1 text-muted capitalize">{{ car.type }}</p>
        <div class="mt-6 grid min-w-0 gap-6 lg:grid-cols-5 lg:items-start">
            <div class="flex min-w-0 flex-col gap-6 lg:col-span-3">
                <VehicleGallery :car="car" />
                <VehicleSpecifications :car="car" class="hidden lg:block" />
            </div>
            <div class="flex min-w-0 flex-col gap-6 lg:col-span-2">
                <section
                    aria-labelledby="asking-price"
                    class="min-w-0 rounded-xl border border-border bg-surface p-5"
                >
                    <h2
                        id="asking-price"
                        class="text-sm font-medium text-foreground"
                    >
                        Asking price
                    </h2>
                    <Price
                        :price="car.price"
                        class="mt-1 block text-3xl font-bold break-words text-foreground sm:text-4xl"
                    />
                    <div
                        class="mt-5 rounded-lg bg-blue-50 p-4 text-foreground sm:p-5"
                    >
                        <template v-if="isOwner">
                            <h3 class="text-xl font-semibold">Your listing</h3>
                            <p class="mt-2">
                                You cannot make an offer on your own vehicle.
                            </p>
                        </template>
                        <template v-else-if="!user">
                            <h3 class="text-xl font-semibold">Make an offer</h3>
                            <p class="mt-2">
                                Sign in or create an account to make an offer on
                                this vehicle.
                            </p>
                            <div
                                class="mt-4 flex flex-col gap-3 sm:flex-row lg:flex-col xl:flex-row"
                            >
                                <Link
                                    :href="route('login')"
                                    class="btn-primary flex min-h-11 flex-1 items-center justify-center text-center"
                                    >Sign in</Link
                                >
                                <Link
                                    :href="route('user-account.create')"
                                    class="btn-outline flex min-h-11 flex-1 items-center justify-center text-center"
                                    >Create account</Link
                                >
                            </div>
                        </template>
                        <template v-else-if="!user.email_verified_at">
                            <h3 class="text-xl font-semibold">Make an offer</h3>
                            <p class="mt-2">
                                Verify your email before making an offer on this
                                vehicle.
                            </p>
                            <Link
                                :href="route('verification.notice')"
                                class="btn-primary mt-4 inline-flex min-h-11 items-center justify-center"
                                >Verify email</Link
                            >
                        </template>
                        <OfferMade v-else-if="offerMade" :offer="offerMade" />
                        <MakeOffer
                            v-else
                            :key="car.id"
                            :car-id="car.id"
                            :price="car.price"
                            @offer-updated="draftOffer = $event"
                        />
                    </div>
                </section>
                <VehicleSpecifications :car="car" class="lg:hidden" />
                <PaymentEstimator
                    :principal="estimatorPrincipal"
                    :is-draft="useDraft"
                />
            </div>
        </div>
    </div>
</template>
<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Price from '@/components/Price.vue';
import VehicleGallery from './Show/Components/VehicleGallery.vue';
import VehicleSpecifications from './Show/Components/VehicleSpecifications.vue';
import PaymentEstimator from './Show/Components/PaymentEstimator.vue';
import MakeOffer from './Show/Components/MakeOffer.vue';
import OfferMade from './Show/Components/OfferMade.vue';
import { paymentBasis } from '@/composables/paymentCalculations.js';
const props = defineProps({
    car: { type: Object, required: true },
    offerMade: Object,
});
const page = usePage();
const user = computed(() => page.props.auth.user);
const isOwner = computed(
    () => user.value && user.value.id === props.car.by_user_id,
);
const eligible = computed(
    () =>
        user.value &&
        user.value.email_verified_at &&
        !isOwner.value &&
        !props.offerMade,
);
const draftOffer = ref(String(props.car.price));
watch(
    () => props.car.id,
    () => {
        draftOffer.value = String(props.car.price);
    },
);
const basis = computed(() =>
    paymentBasis(props.car.price, draftOffer.value, eligible.value),
);
const useDraft = computed(() => basis.value.isDraft);
const estimatorPrincipal = computed(() => basis.value.principal);
</script>
