<template>
    <Box>
        <template #header
            >Offer #{{ props.offer.id }}
            <span
                v-if="props.offer.accepted_at && !props.offer.rejected_at"
                class="ml-1 rounded-md bg-green-500 p-1 text-green-900 uppercase"
                >accepted</span
            >
        </template>

        <section class="flex items-center justify-between">
            <div>
                <Price :price="props.offer.amount" class="text-xl" />

                <div class="text-foreground">
                    Difference <Price :price="difference" />
                </div>

                <div class="text-sm text-foreground">
                    Made by {{ props.offer.bidder.name }}
                </div>

                <div class="text-sm text-foreground">Made on {{ madeOn }}</div>
            </div>
            <div>
                <Link
                    v-if="!props.isSold"
                    method="PUT"
                    class="btn-outline text-xs font-medium text-foreground"
                    as="button"
                    :href="
                        route('seller.offer.accept', { offer: props.offer.id })
                    "
                >
                    Accept
                </Link>
            </div>
        </section>
    </Box>
</template>

<script setup>
import Price from '@/components/Price.vue';
import Box from '@/components/UI/Box.vue';
import offer from '@/routes/car/offer';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    offer: Object,
    carPrice: Number,
    isSold: Boolean,
});
const difference = computed(() => props.offer.amount - props.carPrice);
const madeOn = computed(() => new Date(props.offer.created_at).toDateString());
</script>
