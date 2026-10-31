<template>
    <Filters :filters="filters" />
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
        <Car v-for="car in cars.data" :key="car.id" :car="car" />
    </div>

    <div v-if="cars.data.length" class="w-full flex justify-center mt-8 mb-8">
        <Pagination :links="cars.links" />
    </div>
</template>

<script setup>
import Car from "@/pages/Car/Index/Components/Car.vue";
import Pagination from "@/components/UI/Pagination.vue";
import Filters from "@/pages/Car/Index/Components/Filters.vue";

const props = defineProps({
    cars: Object,
    filters: Object,
});
</script>
