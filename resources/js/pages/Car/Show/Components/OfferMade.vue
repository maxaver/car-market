<template>
    <h3 class="text-xl font-semibold">Your offer</h3>
    <Price
        :price="offer.amount"
        class="mt-2 block text-2xl font-semibold break-words"
    />
    <p class="mt-2">Made on {{ offerMadeOn }}</p>
</template>
<script setup>
import { computed } from 'vue';
import Price from '@/components/Price.vue';
const props = defineProps({ offer: Object });
const offerMadeOn = computed(() =>
    new Date(props.offer.created_at).toDateString(),
);
</script>
