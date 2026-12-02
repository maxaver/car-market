<template>
    <article class="min-w-0">
        <Link
            :href="route('car.show', { car: car.id })"
            class="group flex h-full flex-col overflow-hidden rounded-xl border border-border bg-surface text-foreground hover:border-primary focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-focus"
        >
            <div class="aspect-[16/10] w-full overflow-hidden bg-canvas">
                <img
                    v-if="imageSrc && !imageFailed"
                    :src="imageSrc"
                    alt=""
                    :loading="eager ? 'eager' : 'lazy'"
                    decoding="async"
                    class="h-full w-full object-cover object-center"
                    @error="imageFailed = true"
                />
                <div
                    v-else
                    class="flex h-full flex-col items-center justify-center gap-2 p-4 text-center text-muted"
                >
                    <svg
                        aria-hidden="true"
                        class="h-9 w-9"
                        fill="none"
                        viewBox="0 0 24 24"
                        stroke="currentColor"
                        stroke-width="1.5"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            d="M3 5.75A1.75 1.75 0 0 1 4.75 4h14.5A1.75 1.75 0 0 1 21 5.75v12.5A1.75 1.75 0 0 1 19.25 20H4.75A1.75 1.75 0 0 1 3 18.25V5.75Zm0 10.5 4.5-4.5a1.5 1.5 0 0 1 2.1 0l2.9 2.9 1.4-1.4a1.5 1.5 0 0 1 2.1 0l5 5M15.5 8.5h.01"
                        />
                    </svg>
                    <span class="text-sm font-medium">No image available</span>
                </div>
            </div>
            <div class="flex flex-1 flex-col p-4 sm:p-5">
                <h2
                    class="text-lg leading-snug font-semibold break-words group-hover:text-primary md:text-xl"
                >
                    {{ car.year }} {{ car.brand }} {{ car.model }}
                </h2>
                <p class="mt-1 text-sm text-muted capitalize">{{ car.type }}</p>
                <div class="mt-4 flex flex-wrap items-baseline gap-x-3 gap-y-1">
                    <Price
                        :price="car.price"
                        class="min-w-0 text-2xl font-bold break-words"
                    />
                    <span
                        class="max-w-full min-w-0 text-sm break-words text-muted"
                        >Est. <Price :price="monthlyPayment" />/mo</span
                    >
                </div>
            </div>
        </Link>
    </article>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import Price from '@/components/Price.vue';
import { useMonthlyPayment } from '@/composables/useMonthlyPayment.js';

const props = defineProps({
    car: { type: Object, required: true },
    eager: Boolean,
});
const imageSrc = computed(() => props.car.representative_image?.src ?? null);
const imageFailed = ref(false);
watch(imageSrc, () => {
    imageFailed.value = false;
});
const { monthlyPayment } = useMonthlyPayment(
    computed(() => props.car.price),
    2.5,
    4,
);
</script>
