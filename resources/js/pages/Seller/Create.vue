<template>
    <form @submit.prevent="create">
        <div>
            <div class="col-span-2">
                <label class="label">Year:</label>
                <input v-model.number="form.year" type="text" class="input" />
                <div v-if="form.errors.year" class="input-error">
                    {{ form.errors.year }}
                </div>
            </div>
            <div class="col-span-2">
                <label class="label">Brand:</label>
                <input v-model="form.brand" type="text" class="input" />
                <div v-if="form.errors.brand" class="input-error">
                    {{ form.errors.brand }}
                </div>
            </div>
            <div>
                <label class="label">Model:</label>
                <input v-model="form.model" type="text" class="input" />
                <div v-if="form.errors.model" class="input-error">
                    {{ form.errors.model }}
                </div>
            </div>
            <div>
                <label class="label">Type:</label>
                <input v-model="form.type" type="text" class="input" />
                <div v-if="form.errors.type" class="input-error">
                    {{ form.errors.type }}
                </div>
            </div>
            <div>
                <label class="label">Price:</label>
                <input v-model.number="form.price" type="text" class="input" />
                <div v-if="form.errors.price" class="input-error">
                    {{ form.errors.price }}
                </div>
            </div>
        </div>
        <button type="submit" class="btn-primary">Create Car</button>
    </form>
</template>

<script setup>
import { useForm } from "@inertiajs/vue3";

const form = useForm({
    price: 0,
    year: 0,
    brand: "",
    model: "",
    type: "",
});
const create = () => form.post(route("seller.car.store"));
</script>
