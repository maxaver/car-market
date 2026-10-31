<template>
    <Box>
        <template #header>Upload New Images</template>
        <form @submit.prevent="upload">
            <section class="flex flex-wrap items-center gap-2 my-4">
                <input
                    class="min-w-0 border rounded-md file:px-4 file:py-2 border-gray-700 file::text-gray-400 file:border-0 file:bg-gray-800 file:font-medium file:hover:bg-gray-700 file:hover:cursor-pointer file:mr-4"
                    type="file"
                    multiple
                    @input="addFiles"
                />
                <button
                    class="btn-outline disabled:opacity-25 disabled:cursor-not-allowed"
                    :disabled="!canUpload"
                    type="submit"
                >
                    Upload
                </button>
                <button type="reset" class="btn-outline" @click="reset">
                    Reset
                </button>
            </section>
            <div v-if="imageErrors.length" class="input-error">
                <div v-for="(error, index) in imageErrors" :key="index">
                    {{ error }}
                </div>
            </div>
        </form>
    </Box>
    <Box v-if="car.images.length" class="mt-4">
        <template #header>Current Car Images</template>
        <section class="mt-4 grid grid-cols-3 gap-4">
            <div
                v-for="image in car.images"
                :key="image.id"
                class="flex flex-col justify-between"
            >
                <img :src="image.src" class="rounded-md uniform-image" />
                <Link
                    :href="
                        route('seller.car.image.destroy', {
                            car: props.car.id,
                            image: image.id,
                        })
                    "
                    method="delete"
                    as="button"
                    class="mt-2 btn-outline text-xs"
                >
                    Delete
                </Link>
            </div>
        </section>
    </Box>
</template>

<script setup>
import { computed } from "vue";
import { route } from "ziggy-js";
import Box from "@/components/UI/Box.vue";
import { useForm, router, Link } from "@inertiajs/vue3";

const imageErrors = computed(() => Object.values(form.errors));

const props = defineProps({
    car: Object,
});

const form = useForm({
    images: [],
});

const canUpload = computed(() => form.images.length);

const upload = () => {
    form.post(route("seller.car.image.store", { car: props.car.id }), {
        onSuccess: () => form.reset("images"),
    });
};

const addFiles = (event) => {
    for (const image of event.target.files) {
        form.images.push(image);
    }
};

const reset = () => form.reset("images");
</script>
