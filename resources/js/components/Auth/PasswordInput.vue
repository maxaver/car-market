<template>
    <div class="relative">
        <input
            :id="id"
            ref="input"
            :value="modelValue"
            :type="visible ? 'text' : 'password'"
            :autocomplete="autocomplete"
            :aria-invalid="invalid ? 'true' : undefined"
            :aria-describedby="describedBy || undefined"
            :name="id"
            required
            class="input min-h-12 pr-24"
            @input="$emit('update:modelValue', $event.target.value)"
        />
        <button
            type="button"
            :aria-label="`${visible ? 'Hide' : 'Show'} ${label}`"
            class="absolute inset-y-1 right-1 min-w-16 rounded-md px-2 text-sm font-semibold text-primary hover:text-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
            @click="visible = !visible"
        >
            {{ visible ? 'Hide' : 'Show' }}
        </button>
    </div>
</template>

<script setup>
import { ref } from 'vue';

defineProps({
    id: { type: String, required: true },
    modelValue: { type: String, default: '' },
    label: { type: String, required: true },
    autocomplete: { type: String, required: true },
    invalid: Boolean,
    describedBy: { type: String, default: '' },
});
defineEmits(['update:modelValue']);
const visible = ref(false);
const input = ref(null);
defineExpose({ focus: () => input.value?.focus() });
</script>
