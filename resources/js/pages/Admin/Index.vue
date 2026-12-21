<template>
    <div class="mx-auto max-w-7xl text-foreground">
        <Head title="Moderation" />
        <h1 class="text-3xl font-semibold tracking-tight">
            Vehicle moderation
        </h1>
        <p class="mt-2">Review vehicles and manage their availability.</p>
        <nav aria-label="Moderation filters" class="mt-6 flex flex-wrap gap-2">
            <Link
                v-for="option in options"
                :key="option.value"
                :href="route('admin.cars.index', { filter: option.value })"
                :aria-current="filter === option.value ? 'page' : undefined"
                class="btn-outline inline-flex min-h-11 items-center px-4"
                :class="
                    filter === option.value
                        ? 'border-primary text-primary underline'
                        : ''
                "
                >{{ option.label }}</Link
            >
        </nav>
        <p role="status" class="mt-6 text-sm">
            {{ cars.total }} {{ cars.total === 1 ? 'vehicle' : 'vehicles' }}
        </p>
        <div v-if="cars.data.length" class="mt-4 space-y-3">
            <article
                v-for="car in cars.data"
                :key="car.id"
                class="grid gap-4 rounded-xl border border-border bg-surface p-4 sm:grid-cols-[9rem_1fr_auto]"
            >
                <VehicleImage :src="car.representative_image?.src" />
                <div>
                    <h2 class="text-lg font-semibold break-words">
                        {{ car.year }} {{ car.brand }} {{ car.model }}
                    </h2>
                    <p class="capitalize">
                        {{ car.type }} · {{ car.moderation_status
                        }}<span v-if="car.sold_at"> · Sold</span
                        ><span v-if="car.deleted_at"> · Deleted</span>
                    </p>
                    <Price :price="car.price" class="mt-2 text-xl font-bold" />
                    <p class="mt-2 text-sm">
                        {{ car.images_count }}
                        {{ car.images_count === 1 ? 'photo' : 'photos' }}
                    </p>
                </div>
                <Link
                    :href="route('admin.cars.show', { car: car.id, filter })"
                    :aria-label="`Review ${car.year} ${car.brand} ${car.model}`"
                    class="btn-primary inline-flex min-h-11 items-center self-center px-4"
                    >Review</Link
                >
            </article>
        </div>
        <div v-else class="mt-4 rounded-xl border border-border bg-surface p-6">
            <h2 class="text-xl font-semibold">No vehicles to show</h2>
            <p class="mt-2">No vehicles on this page match this filter.</p>
            <Link
                v-if="cars.current_page > 1"
                :href="cars.first_page_url"
                class="mt-3 inline-block underline"
                >Return to first page</Link
            >
        </div>
        <Pagination
            v-if="cars.last_page > 1"
            :links="cars.links"
            label="Vehicle pagination"
            class="mt-6"
        />
    </div>
</template>
<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Price from '@/components/Price.vue';
import Pagination from '@/components/UI/Pagination.vue';
import VehicleImage from '@/pages/Seller/Components/VehicleImage.vue';
defineProps({ cars: Object, filter: String });
const options = [
    { value: 'pending', label: 'Pending' },
    { value: 'approved', label: 'Approved' },
    { value: 'deleted', label: 'Deleted' },
    { value: 'all', label: 'All vehicles' },
];
</script>
