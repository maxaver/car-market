<template>
    <span class="text-black">
        {{ car.year }} {{ car.brand }} {{ car.model }}
    </span>
</template>
<script setup>
defineProps({
    car: Object,
});
</script>
