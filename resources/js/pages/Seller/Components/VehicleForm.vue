<template>
    <fieldset :disabled="form.processing" class="min-w-0 disabled:opacity-80">
        <section aria-labelledby="vehicle-details-heading">
            <h2 id="vehicle-details-heading" class="text-xl font-semibold">
                Vehicle details
            </h2>
            <p class="mt-2 text-sm">All fields are required.</p>
            <div class="mt-5 grid gap-5 sm:grid-cols-2">
                <div v-for="field in fields" :key="field.name" class="min-w-0">
                    <label
                        :for="`vehicle-${field.name}`"
                        class="label font-semibold"
                        >{{ field.label }}
                        <span aria-hidden="true">*</span></label
                    >
                    <select
                        v-if="field.name === 'type'"
                        id="vehicle-type"
                        v-model="form.type"
                        required
                        class="input min-h-11"
                        :class="{ 'border-red-700': form.errors.type }"
                        :aria-invalid="Boolean(form.errors.type)"
                        :aria-describedby="
                            form.errors.type ? 'vehicle-type-error' : undefined
                        "
                    >
                        <option value="" disabled>Select a type</option>
                        <option v-if="legacyType" :value="legacyType">
                            {{ legacyType }} (existing value)
                        </option>
                        <option
                            v-for="option in vehicleTypes"
                            :key="option.value"
                            :value="option.value"
                        >
                            {{ option.label }}
                        </option>
                    </select>
                    <input
                        v-else
                        :id="`vehicle-${field.name}`"
                        v-model="form[field.name]"
                        type="text"
                        :inputmode="
                            field.name === 'year' ? 'numeric' : undefined
                        "
                        required
                        class="input min-h-11"
                        :class="{ 'border-red-700': form.errors[field.name] }"
                        :aria-invalid="Boolean(form.errors[field.name])"
                        :aria-describedby="
                            form.errors[field.name]
                                ? `vehicle-${field.name}-error`
                                : undefined
                        "
                    />
                    <p
                        v-if="form.errors[field.name]"
                        :id="`vehicle-${field.name}-error`"
                        class="input-error mt-2 break-words"
                    >
                        {{ form.errors[field.name] }}
                    </p>
                </div>
            </div>
        </section>
        <section
            aria-labelledby="asking-price-heading"
            class="mt-8 border-t border-border pt-6"
        >
            <h2 id="asking-price-heading" class="text-xl font-semibold">
                Asking price
            </h2>
            <div class="mt-5 min-w-0 sm:max-w-[calc(50%-0.625rem)]">
                <label for="vehicle-price" class="label font-semibold"
                    >Price (CAD) <span aria-hidden="true">*</span></label
                >
                <input
                    id="vehicle-price"
                    v-model="form.price"
                    type="text"
                    inputmode="numeric"
                    required
                    class="input min-h-11"
                    :class="{ 'border-red-700': form.errors.price }"
                    :aria-invalid="Boolean(form.errors.price)"
                    :aria-describedby="
                        form.errors.price
                            ? 'vehicle-price-help vehicle-price-error'
                            : 'vehicle-price-help'
                    "
                />
                <p id="vehicle-price-help" class="mt-2 text-sm">
                    Enter a whole-dollar amount in Canadian dollars.
                </p>
                <p
                    v-if="form.errors.price"
                    id="vehicle-price-error"
                    class="input-error mt-2 break-words"
                >
                    {{ form.errors.price }}
                </p>
            </div>
        </section>
    </fieldset>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
    form: { type: Object, required: true },
    vehicleTypes: { type: Array, required: true },
    existingType: { type: String, default: '' },
});
const legacyType = computed(() =>
    props.existingType &&
    !props.vehicleTypes.some((option) => option.value === props.existingType)
        ? props.existingType
        : '',
);
const fields = [
    { name: 'year', label: 'Year' },
    { name: 'brand', label: 'Brand' },
    { name: 'model', label: 'Model' },
    { name: 'type', label: 'Type' },
];
function focusFirstError() {
    const name = [...fields.map((field) => field.name), 'price'].find(
        (field) => props.form.errors[field],
    );
    const input = name && document.getElementById(`vehicle-${name}`);
    if (input?.isConnected && !input.disabled) input.focus();
}
defineExpose({ focusFirstError });
</script>
