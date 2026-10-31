<template>
    <h1 class="text-3xl mb-4">Your Cars</h1>
    <section><SellerFilters :filters="filters" /></section>
    <section
        v-if="cars.data.length"
        class="grid grid-cols-1 lg:grid-cols-2 gap-2"
    >
        <Box
            v-for="car in cars.data"
            :key="car.id"
            :class="{ 'border-dashed': car.deleted_at }"
        >
            <div
                v-if="car.sold_at != null"
                class="text-xs font-bold uppercase border border-dashed p-1 border-green-600 text-green-600 inline-block rounded-md mb-2"
            >
                sold
            </div>
            <div
                class="flex flex-col md:flex-row gap-2 md:items-center justify-between"
            >
                <div :class="{ 'opacity-25': car.deleted_at }">
                    <div class="xl:flex items-center gap-2">
                        <Price
                            :price="car.price"
                            class="text-2xl font-medium"
                        />
                        <CarType :car="car" />
                    </div>

                    <CarDetail :car="car" />
                </div>
                <section>
                    <div class="flex items-center gap-1 text-gray-300">
                        <a
                            class="btn-outline text-xs font-medium"
                            :href="route('car.show', { car: car.id })"
                            target="_blank"
                            >Preview</a
                        >
                        <Link
                            class="btn-outline text-xs font-medium"
                            :href="
                                route('seller.car.edit', {
                                    car: car.id,
                                })
                            "
                            >Edit
                        </Link>
                        <Link
                            v-if="!car.deleted_at"
                            class="btn-outline text-xs font-medium"
                            :href="route('seller.car.destroy', { car: car.id })"
                            as="button"
                            method="delete"
                            >Delete
                        </Link>
                        <Link
                            v-else
                            class="btn-outline text-xs font-medium"
                            :href="
                                route('seller.car.restore', {
                                    car: car.id,
                                })
                            "
                            as="button"
                            method="put"
                        >
                            Restore
                        </Link>
                    </div>
                    <div class="mt-2">
                        <Link
                            :href="
                                route('seller.car.image.create', {
                                    car: car.id,
                                })
                            "
                            class="block w-full btn-outline text-xs font-medium text-center"
                            >Images ({{ car.images_count }})
                        </Link>
                    </div>
                    <div class="mt-2">
                        <Link
                            :href="
                                route('seller.car.show', {
                                    car: car.id,
                                })
                            "
                            class="block w-full btn-outline text-xs font-medium text-center"
                        >
                            Offers ({{ car.offers_count }})
                        </Link>
                    </div>
                </section>
            </div>
        </Box>
    </section>
    <EmptyState v-else>No cars yet</EmptyState>
    <section
        v-if="cars.data.length"
        class="w-full flex justify-center mt-4 mb-4"
    >
        <Pagination :links="cars.links" />
    </section>
</template>

<script setup>
import CarDetail from "@/components/CarDetail.vue";
import CarType from "@/components/CarType.vue";
import Price from "@/components/Price.vue";
import Box from "@/components/UI/Box.vue";
import { Link } from "@inertiajs/vue3";
import { route } from "ziggy-js";
import SellerFilters from "@/pages/Seller/Index/Components/SellerFilters.vue";
import Pagination from "@/components/UI/Pagination.vue";
import EmptyState from "@/components/UI/EmptyState.vue";

defineProps({
    cars: Object,
    filters: Object,
});
</script>
