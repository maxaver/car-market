<template>
    <div class="flex flex-col-reverse gap-4 md:grid md:grid-cols-12">
        <Box v-if="car.images.length" class="flex items-center md:col-span-7">
            <div class="grid grid-cols-2 gap-1">
                <img
                    v-for="image in car.images"
                    :key="image.id"
                    :src="image.src"
                    class="image-container"
                />
            </div>
        </Box>
        <EmptyState v-else class="flex items-center md:col-span-7">
            No images
        </EmptyState>
        <div class="flex flex-col gap-4 md:col-span-5">
            <Box>
                <template #header> Basic Information </template>
                <Price :price="car.price" class="text-2xl font-bold" />
                <CarType :car="car" class="text-lg" />
                <CarDetail :car="car" class="text-sm text-white" />
            </Box>
            <Box>
                <template #header> Monthly Payment </template>
                <div>
                    <label class="label"
                        >Interest Rate ({{ interestRate }}%):</label
                    >
                    <input
                        v-model.number="interestRate"
                        type="range"
                        min="0.1"
                        max="30"
                        step="0.1"
                        class="h-4 w-full cursor-pointer appearance-none rounded-lg bg-gray-300"
                    />
                    <label class="label">Duration ({{ duration }} years)</label>
                    <input
                        v-model.number="duration"
                        type="range"
                        min="3"
                        max="35"
                        step="1"
                        class="h-4 w-full cursor-pointer appearance-none rounded-lg bg-gray-300"
                    />

                    <div class="mt-2 text-gray-600 dark:text-gray-300">
                        <div class="text-sm text-white">
                            Your monthly payment
                        </div>
                        <Price
                            :price="monthlyPayment"
                            class="text-2xl font-bold text-gray-300"
                        />
                    </div>

                    <div class="mt-2 text-white">
                        <div class="flex justify-between">
                            <div>Total paid</div>
                            <div>
                                <Price :price="totalPaid" class="font-medium" />
                            </div>
                        </div>
                        <div class="flex justify-between">
                            <div>Principal paid</div>
                            <div>
                                <Price
                                    :price="totalPaid - totalInterest"
                                    class="font-medium"
                                />
                            </div>
                        </div>
                        <div class="flex justify-between">
                            <div>Interest paid</div>
                            <div>
                                <Price
                                    :price="totalInterest"
                                    class="font-medium"
                                />
                            </div>
                        </div>
                    </div>
                </div>
            </Box>
            <div v-if="user && user.email_verified_at">
                <MakeOffer
                    v-if="user && !offerMade"
                    :car-id="car.id"
                    :price="car.price"
                    @offer-updated="offer = $event"
                />
                <OfferMade v-if="user && offerMade" :offer="offerMade" />
            </div>
            <EmptyState v-else>
                <Link
                    v-if="user && !user.email_verified_at"
                    :href="route('verification.notice')"
                    class="cursor-pointer text-green-500"
                    as="button"
                >
                    Verify your Email
                </Link>
                <span v-else>
                    <Link
                        :href="route('login')"
                        class="cursor-pointer text-blue-900"
                        as="button"
                    >
                        Sign-In &nbsp;
                    </Link>
                    or
                    <Link
                        :href="route('user-account.create')"
                        class="cursor-pointer text-blue-900"
                        as="button"
                    >
                        &nbsp;Register
                    </Link>
                </span>
                &nbsp;to&nbsp; make&nbsp; an&nbsp; offer!
            </EmptyState>
        </div>
    </div>
</template>

<script setup>
import CarDetail from '@/components/CarDetail.vue';
import CarType from '@/components/CarType.vue';
import Price from '@/components/Price.vue';
import Box from '@/components/UI/Box.vue';
import { ref, computed } from 'vue';
import { useMonthlyPayment } from '@/composables/useMonthlyPayment.js';
import MakeOffer from '@/pages/Car/Show/Components/MakeOffer.vue';
import OfferMade from './Show/Components/OfferMade.vue';
import { usePage, Link } from '@inertiajs/vue3';
import EmptyState from '@/components/UI/EmptyState.vue';
import { route } from 'ziggy-js';

const interestRate = ref(2.5);
const duration = ref(25);

const props = defineProps({
    car: Object,
    offerMade: Object,
});

const offer = ref(props.car.price);

const { monthlyPayment, totalPaid, totalInterest } = useMonthlyPayment(
    offer,
    interestRate,
    duration,
);

const page = usePage();
const user = computed(() => page.props.auth.user);
</script>
