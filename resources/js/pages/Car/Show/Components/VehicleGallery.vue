<template>
    <section aria-label="Vehicle photos">
        <div class="aspect-[16/10] w-full overflow-hidden rounded-xl bg-canvas">
            <img
                v-if="selected && !primaryFailed"
                :key="selected.id"
                :src="selected.src"
                :alt="`Photo ${selectedIndex + 1} of ${images.length} for ${car.year} ${car.brand} ${car.model}`"
                class="h-full w-full object-contain"
                @error="primaryFailed = true"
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
        <div
            v-if="images.length > 1"
            aria-label="Select a vehicle photo"
            class="mt-3 grid grid-cols-3 gap-3 sm:grid-cols-4"
        >
            <button
                v-for="(image, index) in images"
                :key="image.id"
                type="button"
                :aria-label="`Show photo ${index + 1} of ${images.length}`"
                :aria-pressed="selectedId === image.id"
                class="relative min-h-11 overflow-hidden rounded-lg border-2 bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                :class="
                    selectedId === image.id ? 'border-primary' : 'border-border'
                "
                @click="selectImage(image.id)"
            >
                <img
                    v-if="!thumbnailFailures[image.id]"
                    :src="image.src"
                    alt=""
                    loading="lazy"
                    decoding="async"
                    class="aspect-[16/10] w-full object-cover"
                    @error="thumbnailFailures[image.id] = true"
                />
                <span
                    v-else
                    class="flex aspect-[16/10] items-center justify-center p-1 text-xs text-foreground"
                    >No image available</span
                >
                <span
                    v-if="selectedId === image.id"
                    aria-hidden="true"
                    class="absolute top-1 right-1 rounded bg-surface px-1 text-sm font-bold text-foreground"
                    >✓</span
                >
            </button>
        </div>
    </section>
</template>
<script setup>
import { computed, ref, watch } from 'vue';
const props = defineProps({ car: { type: Object, required: true } });
const images = computed(() =>
    [...(props.car.images || [])].sort((a, b) => a.id - b.id),
);
const selectedId = ref(null);
const primaryFailed = ref(false);
const thumbnailFailures = ref({});
watch(
    () =>
        JSON.stringify([
            props.car.id,
            images.value.map((image) => [image.id, image.src]),
        ]),
    () => {
        selectedId.value = images.value[0]?.id ?? null;
        primaryFailed.value = false;
        thumbnailFailures.value = {};
    },
    { immediate: true },
);
const selectedIndex = computed(() =>
    images.value.findIndex((image) => image.id === selectedId.value),
);
const selected = computed(() => images.value[selectedIndex.value]);
const selectImage = (id) => {
    if (selectedId.value !== id) {
        selectedId.value = id;
        primaryFailed.value = false;
    }
};
</script>
