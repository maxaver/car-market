<template>
    <div class="mx-auto w-full max-w-[960px]">
        <Head title="Edit Vehicle" />
        <Link
            :href="route('seller.car.index')"
            class="inline-block rounded text-sm font-semibold text-primary underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-focus"
            >← Back to your vehicles</Link
        >
        <h1 class="mt-6 text-3xl font-bold tracking-tight">Edit vehicle</h1>
        <p class="mt-2">Update the details for your vehicle listing.</p>
        <p class="mt-5 text-lg font-semibold break-words">{{ vehicleName }}</p>
        <form
            class="mt-4 rounded-xl border border-border bg-surface p-4 sm:p-6"
            novalidate
            @submit.prevent="submit"
        >
            <VehicleForm
                ref="vehicleForm"
                :form="form"
                :vehicle-types="vehicleTypes"
                :existing-type="car.type"
            />
            <div
                class="mt-6 flex flex-col gap-3 border-t border-border pt-6 sm:flex-row sm:justify-end"
            >
                <button
                    type="submit"
                    class="btn-primary min-h-11 px-5"
                    :disabled="form.processing"
                >
                    {{ form.processing ? 'Saving changes…' : 'Save changes' }}
                </button>
                <Link
                    :href="route('seller.car.index')"
                    class="btn-outline flex min-h-11 items-center justify-center px-5"
                    >Cancel</Link
                >
            </div>
            <p role="status" class="sr-only">
                {{ form.processing ? 'Saving changes…' : '' }}
            </p>
        </form>
    </div>
</template>
<script setup>
import { nextTick, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import VehicleForm from './Components/VehicleForm.vue';
const props = defineProps({
    car: { type: Object, required: true },
    vehicleTypes: { type: Array, required: true },
});
const vehicleName = `${props.car.year} ${props.car.brand} ${props.car.model}`;
const form = useForm({
    year: String(props.car.year ?? ''),
    brand: props.car.brand ?? '',
    model: props.car.model ?? '',
    type: props.car.type ?? '',
    price: String(props.car.price ?? ''),
});
const vehicleForm = ref(null);
let hasErrors = false;
function submit() {
    if (form.processing) return;
    hasErrors = false;
    form.put(route('seller.car.update', { car: props.car.id }), {
        onError: () => {
            hasErrors = true;
        },
        onFinish: async () => {
            if (hasErrors) {
                await nextTick();
                vehicleForm.value?.focusFirstError();
            }
        },
    });
}
</script>
