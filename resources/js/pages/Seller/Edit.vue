<template>
    <form @submit.prevent="update">
        <div>
            <label class="label">Year:</label>
            <input v-model.number="form.year" type="text" class="input" />
            <div v-if="form.errors.year">
                {{ form.errors.year }}
            </div>
        </div>
        <div>
            <label class="label">Brand:</label>
            <input v-model="form.brand" type="text" class="input" />
            <div v-if="form.errors.brand">
                {{ form.errors.brand }}
            </div>
        </div>
        <div>
            <label class="label">Model:</label>
            <input v-model="form.model" type="text" class="input" />
            <div v-if="form.errors.model">
                {{ form.errors.model }}
            </div>
        </div>
        <div>
            <label class="label">Type:</label>
            <input v-model="form.type" type="text" class="input" />
            <div v-if="form.errors.type">
                {{ form.errors.type }}
            </div>
        </div>
        <div>
            <label class="label">Price:</label>
            <input v-model.number="form.price" type="text" class="input" />
            <div v-if="form.errors.price">
                {{ form.errors.price }}
            </div>
        </div>
        <button type="submit" class="btn-primary">Update Car</button>
    </form>
</template>

<script setup>
import { useForm } from '@inertiajs/vue3';
const props = defineProps({
    car: Object,
});
const form = useForm({
    price: props.car.price || 0,
    year: props.car.year || 0,
    brand: props.car.brand || '',
    model: props.car.model || '',
    type: props.car.type || '',
});
const update = () =>
    form.put(route('seller.car.update', { car: props.car.id }));
</script>
