<template>
    <div>
        <span class="text-sm font-bold capitalize">{{ car.type }}</span>
    </div>
</template>
<script setup>
defineProps({
    car: Object,
});
</script>
