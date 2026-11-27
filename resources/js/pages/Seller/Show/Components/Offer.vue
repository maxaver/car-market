<template>
    <article class="rounded-xl border border-border bg-surface p-4 sm:p-5">
        <div
            class="grid gap-4 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] md:items-center"
        >
            <div class="min-w-0">
                <h3 class="text-sm font-semibold">Offer #{{ offer.id }}</h3>
                <p class="mt-2 break-words">Made by {{ offer.bidder.name }}</p>
                <p class="text-sm text-muted">Made on {{ madeOn }}</p>
            </div>
            <div class="min-w-0">
                <p class="text-2xl font-bold break-all">
                    <Price :price="offer.amount" />
                </p>
                <p class="mt-1 text-sm">{{ differenceText }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-3 md:justify-end">
                <span
                    class="rounded-md bg-slate-100 px-2 py-1 text-sm font-semibold"
                    >{{ status }}</span
                >
                <button
                    v-if="eligible"
                    type="button"
                    :aria-label="`Accept offer #${offer.id} for ${formatPrice(offer.amount)}`"
                    class="btn-primary min-h-11 w-full px-4 sm:w-auto"
                    @click="$emit('accept', offer)"
                >
                    Accept offer
                </button>
            </div>
        </div>
    </article>
</template>
<script setup>
import { computed } from 'vue';
import Price from '@/components/Price.vue';
import { formatPrice } from '@/composables/formatPrice.js';
const props = defineProps({
    offer: Object,
    carPrice: [Number, String],
    eligible: Boolean,
});
defineEmits(['accept']);
const difference = computed(
    () => Number(props.offer.amount) - Number(props.carPrice),
);
const differenceText = computed(() =>
    difference.value === 0
        ? 'At asking price'
        : `${formatPrice(Math.abs(difference.value))} ${difference.value < 0 ? 'below' : 'above'} asking`,
);
const status = computed(() =>
    props.offer.rejected_at
        ? 'Rejected'
        : props.offer.accepted_at
          ? 'Accepted'
          : 'Pending',
);
const madeOn = computed(() =>
    new Date(props.offer.created_at).toLocaleDateString('en-CA', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
    }),
);
</script>
