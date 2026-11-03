<template>
    <Box>
        <div class="border-md">
            <Link :href="route('car.show', { car: car.id })">
                <div class="flex items-center">
                    <Price :price="car.price" class="text-2xl font-bold" />
                    <div class="text-xs text-black">
                        &nbsp &nbsp &nbsp<Price :price="monthlyPayment" /> /
                        Month
                    </div>
                </div>
                <CarType :car="car" class="text-lg" />
                <CarDetail :car="car" class="text-black" />
            </Link>
            &nbsp;
        </div>
    </Box>
</template>

<script setup>
import CarDetail from '@/components/CarDetail.vue';
import { Link } from '@inertiajs/vue3';
import Box from '@/components/UI/Box.vue';
import CarType from '@/components/CarType.vue';
import Price from '@/components/Price.vue';
import { useMonthlyPayment } from '@/composables/useMonthlyPayment.js';
const props = defineProps({
    car: Object,
});
const { monthlyPayment } = useMonthlyPayment(props.car.price, 2.5, 4);
</script>
