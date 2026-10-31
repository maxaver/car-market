<template>
    <div>
        <span class="font-bold text-sm capitalize">{{ car.type }}</span>
    </div>
</template>
<script setup>
defineProps({
    car: Object,
});
</script>
