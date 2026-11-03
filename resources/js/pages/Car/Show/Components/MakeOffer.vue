<template>
    <Box>
        <template #header>Make an Offer</template>
        <div>
            <form @submit.prevent="makeOffer">
                <input v-model.number="form.amount" type="text" class="input" />
                <input
                    v-model.number="form.amount"
                    type="range"
                    :min="min"
                    :max="max"
                    step="1000"
                    class="mt-2 h-4 w-full cursor-pointer appearance-none rounded-lg bg-gray-200 dark:bg-gray-700"
                />

                <button type="submit" class="btn-outline mt-2 w-full text-sm">
                    Make an Offer
                </button>
                {{ form.errors.amount }}
            </form>
        </div>
        <div class="mt-2 flex justify-between text-gray-500">
            <div>Difference</div>
            <div>
                <Price :price="difference" />
            </div>
        </div>
    </Box>
</template>

<script setup>
import Price from '@/components/Price.vue';
import Box from '@/components/UI/Box.vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import { debounce } from 'lodash-es';

const props = defineProps({
    carId: Number,
    price: Number,
});
const form = useForm({
    amount: props.price,
});

const makeOffer = () =>
    form.post(route('car.offer.store', { car: props.carId }), {
        preserveScroll: true,
        preserveState: true,
    });

const difference = computed(() => form.amount - props.price);
const min = computed(() => Math.round(props.price / 2));
const max = computed(() => Math.round(props.price * 2));

const emit = defineEmits(['offerUpdated']);

watch(
    () => form.amount,
    debounce((value) => emit('offerUpdated', value), 200),
);
</script>
