<template>
    <div class="mb-4">
        <Link
            :href="route('seller.car.index')"
            class="text-primary underline underline-offset-2 hover:text-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
        >
            ← Go back to Cars
        </Link>
    </div>

    <section class="flex flex-col-reverse gap-4 md:grid md:grid-cols-12">
        <Box v-if="!hasOffers" class="flex flex-col gap-4 md:col-span-7">
            <div class="w-full text-center font-medium text-gray-500">
                No offers
            </div>
        </Box>
        <div v-else class="flex flex-col gap-4 md:col-span-7">
            <Offer
                v-for="offer in car.offers"
                :key="offer.id"
                class="mb-4 md:col-span-7"
                :offer="offer"
                :car-price="car.price"
                :is-sold="car.sold_at != null"
            />
        </div>
        <div class="col-span-5">
            <Box>
                <template #header>Basic Info</template>
                <Price :price="car.price" class="text-2xl font-bold" />
                <br />
                <CarDetail :car="car" class="text-lg" />
                <CarType :car="car" class="text-foreground" />
            </Box>
            <Box v-if="car.deleted_at" id="images" class="mt-4">
                <template #header>Car Images</template>
                <div
                    v-if="car.images.length"
                    class="mt-4 grid grid-cols-2 gap-2"
                >
                    <img
                        v-for="(image, index) in car.images"
                        :key="image.id"
                        :src="image.src"
                        :alt="`Car photo ${index + 1}`"
                        class="uniform-image rounded-md"
                    />
                </div>
                <p v-else class="mt-2">No images</p>
            </Box>
        </div>
    </section>
</template>

<script setup>
import CarDetail from '@/components/CarDetail.vue';
import CarType from '@/components/CarType.vue';
import Price from '@/components/Price.vue';
import Box from '@/components/UI/Box.vue';
import Offer from '@/pages/Seller/Show/Components/Offer.vue';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ car: Object });

const hasOffers = computed(() => props.car.offers.length);
</script>
