<template>
    <div class="aspect-[16/10] overflow-hidden rounded-lg bg-canvas">
        <img
            v-if="src && !failed"
            :src="src"
            :alt="alt"
            class="h-full w-full object-cover"
            loading="lazy"
            @error="failed = true"
        />
        <div
            v-else
            class="flex h-full items-center justify-center p-3 text-center text-sm text-muted"
        >
            No image available
        </div>
    </div>
</template>
<script setup>
import { ref, watch } from 'vue';
const props = defineProps({ src: String, alt: { type: String, default: '' } });
const failed = ref(false);
watch(
    () => props.src,
    () => {
        failed.value = false;
    },
);
</script>
