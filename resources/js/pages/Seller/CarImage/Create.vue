<template>
    <Box>
        <template #header>Upload New Images</template>
        <form @submit.prevent="upload">
            <section class="my-4 flex flex-wrap items-center gap-2">
                <input
                    class="min-w-0 rounded-md border border-muted bg-surface text-foreground file:mr-4 file:border-0 file:border-r file:border-muted file:bg-gray-100 file:px-4 file:py-2 file:font-medium file:text-foreground file:hover:cursor-pointer file:hover:bg-gray-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                    type="file"
                    multiple
                    @input="addFiles"
                />
                <button
                    class="btn-outline"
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
    <div v-if="$page.props.flash.error" class="input-error mt-4" role="alert">
        {{ $page.props.flash.error }}
    </div>
    <Box v-if="car.images.length" class="mt-4">
        <template #header>Current Car Images</template>
        <section class="mt-4 grid grid-cols-3 gap-4">
            <div
                v-for="image in car.images"
                :key="image.id"
                class="flex flex-col justify-between"
            >
                <img :src="image.src" class="uniform-image rounded-md" />
                <Link
                    :href="
                        route('seller.car.image.destroy', {
                            car: props.car.id,
                            image: image.id,
                        })
                    "
                    method="delete"
                    as="button"
                    class="btn-outline mt-2 text-xs"
                >
                    Delete
                </Link>
            </div>
        </section>
    </Box>
</template>

<script setup>
import { computed } from 'vue';
import { route } from 'ziggy-js';
import Box from '@/components/UI/Box.vue';
import { useForm, router, Link } from '@inertiajs/vue3';

const imageErrors = computed(() => Object.values(form.errors));

const props = defineProps({
    car: Object,
});

const form = useForm({
    images: [],
});

const canUpload = computed(() => form.images.length);

const upload = () => {
    form.post(route('seller.car.image.store', { car: props.car.id }), {
        onSuccess: () => form.reset('images'),
    });
};

const addFiles = (event) => {
    for (const image of event.target.files) {
        form.images.push(image);
    }
};

const reset = () => form.reset('images');
</script>
