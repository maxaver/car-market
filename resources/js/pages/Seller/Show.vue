<template>
    <div class="mb-4">
        <Link :href="route('seller.car.index')"> ← Go back to Cars </Link>
    </div>

    <section class="flex flex-col-reverse md:grid md:grid-cols-12 gap-4">
        <Box v-if="!hasOffers" class="md:col-span-7 flex flex-col gap-4">
            <div class="w-full text-center font-medium text-gray-500">
                No offers
            </div>
        </Box>
        <div v-else class="md:col-span-7 flex flex-col gap-4">
            <Offer
                v-for="offer in car.offers"
                :key="offer.id"
                class="md:col-span-7 mb-4"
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
                <CarType :car="car" class="text-white" />
            </Box>
        </div>
    </section>
</template>

<script setup>
import CarDetail from "@/components/CarDetail.vue";
import CarType from "@/components/CarType.vue";
import Price from "@/components/Price.vue";
import Box from "@/components/UI/Box.vue";
import Offer from "@/pages/Seller/Show/Components/Offer.vue";
import { Link } from "@inertiajs/vue3";
import { computed } from "vue";

const props = defineProps({ car: Object });

const hasOffers = computed(() => props.car.offers.length);
</script>
