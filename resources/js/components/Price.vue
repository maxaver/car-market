<template>
    <span>{{ formattedPrice }}</span>
</template>

<script setup>
import { computed } from 'vue';
import { formatPrice } from '@/composables/formatPrice.js';

const props = defineProps({
    price: [Number, String],
});

const formattedPrice = computed(() => formatPrice(props.price));
</script>
