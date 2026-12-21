<template>
    <div class="mx-auto w-full max-w-[960px]">
        <Head title="Add Vehicle" />
        <Link
            :href="route('seller.car.index')"
            class="inline-block rounded text-sm font-semibold text-primary underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-focus"
            >← Back to your vehicles</Link
        >
        <h1 class="mt-6 text-3xl font-bold tracking-tight">Add a vehicle</h1>
        <p class="mt-2">Enter the details for your vehicle listing.</p>
        <form
            class="mt-6 rounded-xl border border-border bg-surface p-4 sm:p-6"
            novalidate
            @submit.prevent="submit"
        >
            <VehicleForm
                ref="vehicleForm"
                :form="form"
                :vehicle-types="vehicleTypes"
            />
            <p class="mt-6 rounded-lg bg-canvas p-4 text-sm">
                You can add photos after creating your listing from your
                vehicles dashboard.
            </p>
            <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:justify-end">
                <button
                    type="submit"
                    class="btn-primary min-h-11 px-5"
                    :disabled="form.processing"
                >
                    {{ form.processing ? 'Adding vehicle…' : 'Add vehicle' }}
                </button>
                <Link
                    :href="route('seller.car.index')"
                    class="btn-outline flex min-h-11 items-center justify-center px-5"
                    >Cancel</Link
                >
            </div>
            <p role="status" class="sr-only">
                {{ form.processing ? 'Adding vehicle…' : '' }}
            </p>
        </form>
    </div>
</template>
<script setup>
import { nextTick, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import VehicleForm from './Components/VehicleForm.vue';
defineProps({ vehicleTypes: { type: Array, required: true } });
const form = useForm({ year: '', brand: '', model: '', type: '', price: '' });
const vehicleForm = ref(null);
let hasErrors = false;
function submit() {
    if (form.processing) return;
    hasErrors = false;
    form.post(route('seller.car.store'), {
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
