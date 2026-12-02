<template>
    <div class="mx-auto max-w-7xl pb-10">
        <Head title="Cars for Sale" />
        <header class="pt-6 sm:pt-8">
            <h1
                class="text-3xl font-bold tracking-tight text-foreground sm:text-4xl"
            >
                Cars for sale
            </h1>
            <p class="mt-2 text-base text-foreground sm:text-lg">
                Find the right car for your next journey.
            </p>
        </header>

        <Filters :filters="filters" />

        <p
            role="status"
            aria-atomic="true"
            class="mt-8 mb-4 font-medium text-foreground"
        >
            {{ resultMessage }}
        </p>

        <div
            v-if="cars.data.length"
            class="grid grid-cols-1 items-stretch gap-5 md:grid-cols-2 xl:grid-cols-3"
        >
            <Car
                v-for="(car, index) in cars.data"
                :key="car.id"
                :car="car"
                :eager="index < 3"
            />
        </div>
        <section
            v-else
            aria-labelledby="catalogue-empty-title"
            class="rounded-xl border border-border bg-surface px-6 py-12 text-center"
        >
            <svg
                aria-hidden="true"
                class="mx-auto h-10 w-10 text-muted"
                fill="none"
                viewBox="0 0 24 24"
                stroke="currentColor"
                stroke-width="1.5"
            >
                <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    d="M5 17h14m-13 0-1 2m13-2 1 2M4 14l1.4-4.2A2 2 0 0 1 7.3 8.4h9.4a2 2 0 0 1 1.9 1.4L20 14v3H4v-3Zm2.5 0h.01M17.5 14h.01"
                />
            </svg>
            <h2
                id="catalogue-empty-title"
                class="mt-4 text-xl font-semibold text-foreground"
            >
                {{ emptyState.title }}
            </h2>
            <p class="mt-2 text-foreground">{{ emptyState.description }}</p>
            <Link
                v-if="emptyState.action"
                :href="emptyState.href"
                preserve-scroll
                class="btn-primary mt-5 inline-flex min-h-11 items-center px-4"
            >
                {{ emptyState.action }}
            </Link>
        </section>

        <CataloguePagination
            v-if="cars.data.length && cars.last_page > 1"
            class="mt-8"
            :links="cars.links"
        />
    </div>
</template>

<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import Car from '@/pages/Car/Index/Components/Car.vue';
import Filters from '@/pages/Car/Index/Components/Filters.vue';
import CataloguePagination from '@/pages/Car/Index/Components/CataloguePagination.vue';

const props = defineProps({
    cars: { type: Object, required: true },
    filters: { type: Object, required: true },
    hasAvailableCars: { type: Boolean, required: true },
});

const resultMessage = computed(() => {
    const { from, to, total } = props.cars;
    const noun = total === 1 ? 'vehicle' : 'vehicles';
    return from !== null && to !== null
        ? `Showing ${from}–${to} of ${total} ${noun}`
        : total > 0
          ? `No vehicles on this page. ${total} ${noun} available.`
          : 'No vehicles to show.';
});

const emptyState = computed(() => {
    if (props.cars.total > 0) {
        const query = Object.fromEntries(
            Object.entries(props.filters).filter(([, value]) => value !== null),
        );
        return {
            title: 'No cars on this page',
            description: 'Return to the first page to continue browsing.',
            action: 'Return to results',
            href: route('car.index', query),
        };
    }
    if (props.hasAvailableCars) {
        return {
            title: 'No matching cars',
            description: 'Try adjusting your price range.',
            action: 'Clear filters',
            href: route('car.index'),
        };
    }
    return {
        title: 'No cars available yet',
        description: 'Please check back soon for new listings.',
    };
});
</script>
