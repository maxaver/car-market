<template>
    <section aria-label="Vehicle specifications" class="min-w-0">
        <h2 class="mb-3 text-xl font-semibold text-foreground">
            Vehicle specifications
        </h2>
        <dl
            class="grid gap-4 rounded-xl border border-border bg-surface p-5 sm:grid-cols-2 lg:grid-cols-4"
        >
            <div
                v-for="spec in specifications"
                :key="spec.label"
                class="flex min-w-0 justify-between gap-3 sm:block"
            >
                <dt class="text-sm text-muted">{{ spec.label }}</dt>
                <dd
                    class="min-w-0 text-right font-semibold break-words text-foreground sm:mt-1 sm:text-left"
                >
                    {{ spec.value }}
                </dd>
            </div>
        </dl>
    </section>
</template>
<script setup>
import { computed } from 'vue';

const props = defineProps({ car: { type: Object, required: true } });
const specifications = computed(() => [
    { label: 'Year', value: props.car.year },
    { label: 'Brand', value: props.car.brand },
    { label: 'Model', value: props.car.model },
    { label: 'Type', value: props.car.type },
]);
</script>
