<template>
    <div class="mx-auto w-full max-w-6xl">
        <Head title="Manage Vehicle Photos" />
        <Link
            :href="route('seller.car.index')"
            class="inline-block rounded text-sm font-semibold text-primary underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-focus"
            >← Back to your vehicles</Link
        >
        <h1 class="mt-6 text-3xl font-bold tracking-tight">
            Manage vehicle photos
        </h1>
        <p class="mt-2">
            {{
                car.sold_at
                    ? 'Photos for sold vehicles are read-only.'
                    : 'Add and remove photos for your vehicle listing.'
            }}
        </p>
        <div class="mt-5 flex flex-wrap items-center gap-3">
            <p class="min-w-0 text-lg font-semibold break-words">
                {{ vehicleName }}
            </p>
            <span
                v-if="car.sold_at"
                class="rounded-md bg-slate-100 px-2 py-1 text-sm font-medium"
                >Sold</span
            >
        </div>

        <section
            v-if="!car.sold_at"
            aria-labelledby="upload-heading"
            class="mt-6 rounded-xl border border-border bg-surface p-4 sm:p-6"
        >
            <h2 id="upload-heading" class="text-xl font-semibold">
                Upload photos
            </h2>
            <p id="photo-requirements" class="mt-2 text-sm">
                JPEG or PNG, up to 5 files per upload and 5,000 KB per file. You
                can upload additional batches.
            </p>
            <form class="mt-5" @submit.prevent="upload">
                <label for="photo-files" class="label font-semibold"
                    >Choose photos</label
                >
                <input
                    id="photo-files"
                    ref="fileInput"
                    type="file"
                    accept=".jpeg,.jpg,.png,image/jpeg,image/png"
                    multiple
                    :disabled="busy"
                    :aria-invalid="Boolean(form.errors.images) || hasFileErrors"
                    :aria-describedby="
                        [
                            'photo-requirements',
                            form.errors.images ? 'photo-batch-error' : '',
                            hasFileErrors ? 'photo-file-errors' : '',
                        ]
                            .filter(Boolean)
                            .join(' ')
                    "
                    class="block min-h-11 w-full max-w-full min-w-0 rounded-md border border-muted bg-surface text-sm text-foreground file:mr-3 file:min-h-11 file:border-0 file:border-r file:border-muted file:bg-gray-100 file:px-4 file:font-medium focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus disabled:opacity-60"
                    @change="addFiles"
                />
                <p v-if="selections.length" class="mt-2 text-sm">
                    Your selected files are listed below. You can choose more
                    files.
                </p>
                <p v-if="overLimit" class="input-error mt-3" role="status">
                    Remove {{ selections.length - 5 }}
                    {{ selections.length - 5 === 1 ? 'file' : 'files' }} to
                    upload a maximum of 5 at a time.
                </p>
                <p
                    v-if="form.errors.images"
                    id="photo-batch-error"
                    class="input-error mt-3 break-words"
                >
                    {{ form.errors.images }}
                </p>
                <p
                    v-if="hasFileErrors"
                    id="photo-file-errors"
                    class="input-error mt-3"
                >
                    Review the errors in the selected file list below.
                </p>
                <p
                    v-if="uploadError"
                    class="input-error mt-3 break-words"
                    role="alert"
                >
                    {{ uploadError }}
                </p>
                <div v-if="selections.length" class="mt-5">
                    <h3 class="font-semibold">
                        Selected files ({{ selections.length }})
                    </h3>
                    <ul
                        class="mt-3 divide-y divide-border rounded-lg border border-border"
                    >
                        <li
                            v-for="(selection, index) in selections"
                            :key="selection.id"
                            class="flex min-w-0 items-center gap-3 p-3"
                        >
                            <div class="min-w-0 flex-1">
                                <p class="font-medium break-all">
                                    {{ selection.file.name }}
                                </p>
                                <p class="mt-1 text-sm">
                                    {{ fileSize(selection.file.size) }}
                                </p>
                                <p
                                    v-if="form.errors[`images.${index}`]"
                                    :id="`file-error-${selection.id}`"
                                    class="input-error mt-2 break-words"
                                >
                                    {{ form.errors[`images.${index}`] }}
                                </p>
                            </div>
                            <button
                                type="button"
                                class="btn-outline min-h-11 shrink-0 px-3"
                                :disabled="busy"
                                :aria-label="`Remove ${selection.file.name}, selected file ${index + 1}`"
                                :aria-describedby="
                                    form.errors[`images.${index}`]
                                        ? `file-error-${selection.id}`
                                        : undefined
                                "
                                @click="removeFile(selection.id)"
                            >
                                Remove
                            </button>
                        </li>
                    </ul>
                </div>
                <div v-if="form.processing" class="mt-5">
                    <label
                        v-if="progressPercent !== null && progressPercent < 100"
                        for="upload-progress"
                        class="text-sm font-medium"
                        >Uploading photos… {{ progressPercent }}%</label
                    >
                    <p v-else class="text-sm font-medium">
                        {{
                            progressPercent === 100
                                ? 'Finishing upload…'
                                : 'Uploading photos…'
                        }}
                    </p>
                    <progress
                        v-if="progressPercent !== null && progressPercent < 100"
                        id="upload-progress"
                        :value="progressPercent"
                        max="100"
                        class="mt-2 h-2 w-full accent-primary"
                    >
                        {{ progressPercent }}%
                    </progress>
                    <progress
                        v-else
                        class="mt-2 h-2 w-full accent-primary"
                        aria-label="Upload processing"
                    ></progress>
                </div>
                <p role="status" class="sr-only">
                    {{
                        form.processing
                            ? progressPercent === 100
                                ? 'Finishing upload…'
                                : 'Uploading photos…'
                            : ''
                    }}
                </p>
                <div class="mt-5 flex flex-col gap-3 sm:flex-row">
                    <button
                        type="submit"
                        class="btn-primary min-h-11 px-5"
                        :disabled="!canUpload"
                    >
                        Upload photos
                    </button>
                    <button
                        v-if="selections.length"
                        type="button"
                        class="btn-outline min-h-11 px-5"
                        :disabled="busy"
                        @click="clearSelection"
                    >
                        Clear selection
                    </button>
                </div>
            </form>
        </section>

        <div
            v-if="$page.props.flash.error || deleteError"
            ref="errorHeading"
            tabindex="-1"
            role="alert"
            class="input-error mt-5 rounded-lg border border-red-700 bg-surface p-4"
        >
            {{ deleteError || $page.props.flash.error }}
        </div>
        <section
            aria-labelledby="photos-heading"
            class="mt-6 rounded-xl border border-border bg-surface p-4 sm:p-6"
        >
            <h2
                id="photos-heading"
                ref="photosHeading"
                tabindex="-1"
                class="text-xl font-semibold"
            >
                Existing photos ({{ car.images.length }})
            </h2>
            <p class="mt-2 text-sm">
                Your earliest uploaded photo is used in listing cards.
                <span v-if="!car.sold_at"
                    >If you delete it, the next remaining photo is used.</span
                >
            </p>
            <ul
                v-if="car.images.length"
                class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3"
            >
                <li
                    v-for="(image, index) in car.images"
                    :key="image.id"
                    class="min-w-0 rounded-lg border border-border p-3"
                >
                    <VehicleImage
                        :src="image.src"
                        :alt="`${vehicleName}, photo ${index + 1}`"
                    />
                    <button
                        v-if="!car.sold_at"
                        type="button"
                        class="mt-3 min-h-11 rounded-md border border-red-700 px-4 font-medium text-red-700 hover:bg-red-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus disabled:opacity-60"
                        :disabled="busy"
                        :aria-label="`Delete photo ${index + 1} for ${vehicleName}`"
                        @click="openDelete(image, index)"
                    >
                        Delete photo
                    </button>
                </li>
            </ul>
            <div v-else class="mt-5 rounded-lg bg-canvas p-5">
                <svg
                    aria-hidden="true"
                    class="mb-3 h-6 w-6 text-muted"
                    fill="none"
                    viewBox="0 0 24 24"
                    stroke="currentColor"
                    stroke-width="1.8"
                >
                    <rect x="3" y="4" width="18" height="16" rx="2" />
                    <circle cx="8" cy="9" r="1.5" />
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        d="m4 18 5-5 3 3 3-4 5 6"
                    />
                </svg>
                <h3 class="font-semibold">No photos yet</h3>
                <p class="mt-2 text-sm">
                    Choose files in the upload section above to add photos to
                    this vehicle.
                </p>
            </div>
        </section>
        <ConfirmDialog
            ref="dialog"
            id="delete-photo"
            :processing="deleting"
            processing-text="Deleting photo…"
            confirm-text="Delete photo"
            @confirm="deletePhoto"
        >
            <template #title>Delete photo?</template>
            <p>
                Delete photo {{ selectedPhoto?.number }} for {{ vehicleName }}?
                This removes the stored photo.
            </p>
        </ConfirmDialog>
    </div>
</template>
<script setup>
import { computed, nextTick, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import VehicleImage from '../Components/VehicleImage.vue';
import ConfirmDialog from '../Components/ConfirmDialog.vue';

const props = defineProps({ car: { type: Object, required: true } });
const vehicleName = `${props.car.year} ${props.car.brand} ${props.car.model}`;
const form = useForm({ images: [] });
const selections = ref([]);
const fileInput = ref(null);
const photosHeading = ref(null);
const errorHeading = ref(null);
const dialog = ref(null);
const selectedPhoto = ref(null);
const deleting = ref(false);
const deleteError = ref('');
const uploadError = ref('');
let nextId = 0;
let focusUpload = false;
const busy = computed(() => form.processing || deleting.value);
const overLimit = computed(() => selections.value.length > 5);
const hasFileErrors = computed(() =>
    selections.value.some((_, index) =>
        Boolean(form.errors[`images.${index}`]),
    ),
);
const canUpload = computed(
    () => !busy.value && selections.value.length > 0 && !overLimit.value,
);
const progressPercent = computed(() =>
    typeof form.progress?.percentage === 'number'
        ? Math.min(100, Math.max(0, form.progress.percentage))
        : null,
);
function fileSize(bytes) {
    const kilobytes = bytes / 1024;
    if (bytes > 0 && kilobytes < 0.05) return '<0.1 KB';
    if (kilobytes > 5000 && kilobytes < 5000.05) return '>5,000 KB';
    return `${new Intl.NumberFormat('en-CA', { maximumFractionDigits: 1 }).format(kilobytes)} KB`;
}
function syncSelection() {
    form.images = selections.value.map((item) => item.file);
    form.clearErrors();
    uploadError.value = '';
}
function addFiles(event) {
    if (busy.value) return;
    selections.value.push(
        ...Array.from(event.target.files, (file) => ({ id: nextId++, file })),
    );
    event.target.value = '';
    syncSelection();
}
function removeFile(id) {
    if (busy.value) return;
    selections.value = selections.value.filter((item) => item.id !== id);
    syncSelection();
}
function clearSelection() {
    if (busy.value) return;
    selections.value = [];
    if (fileInput.value) fileInput.value.value = '';
    syncSelection();
}
function upload() {
    if (!canUpload.value) return;
    uploadError.value = '';
    focusUpload = false;
    form.post(route('seller.car.image.store', { car: props.car.id }), {
        preserveScroll: true,
        onSuccess: (page) => {
            if (page.props.flash?.success === 'Images Uploaded!') {
                selections.value = [];
                form.images = [];
                if (fileInput.value) fileInput.value.value = '';
            } else {
                uploadError.value =
                    page.props.flash?.error ||
                    'The upload could not be confirmed. Check the photos and try again.';
                focusUpload = true;
            }
        },
        onError: () => {
            focusUpload = true;
        },
        onHttpException: (response) => {
            uploadError.value =
                response.status === 413
                    ? 'The upload is too large. Choose a smaller batch and check each file size.'
                    : 'The upload could not be completed. Please try again.';
            focusUpload = true;
            return false;
        },
        onNetworkError: () => {
            uploadError.value =
                'The network request failed. Check the existing photos before trying again.';
            focusUpload = true;
            return false;
        },
        onFinish: async () => {
            if (focusUpload) {
                await nextTick();
                fileInput.value?.focus();
            }
        },
    });
}
function openDelete(image, index) {
    if (busy.value) return;
    deleteError.value = '';
    selectedPhoto.value = { id: image.id, number: index + 1 };
    dialog.value.open();
}
function deletePhoto() {
    if (busy.value || !selectedPhoto.value) return;
    deleting.value = true;
    deleteError.value = '';
    router.delete(
        route('seller.car.image.destroy', {
            car: props.car.id,
            image: selectedPhoto.value.id,
        }),
        {
            preserveScroll: true,
            onSuccess: async (page) => {
                dialog.value?.close();
                if (page.props.flash?.success === 'Image was deleted!') {
                    await nextTick();
                    photosHeading.value?.focus();
                } else {
                    deleteError.value =
                        page.props.flash?.error ||
                        'The photo could not be deleted. Please try again.';
                    await nextTick();
                    errorHeading.value?.focus();
                }
            },
            onHttpException: () => {
                dialog.value?.close();
                deleteError.value =
                    'The photo could not be deleted. Refresh the page and try again.';
                nextTick(() => errorHeading.value?.focus());
                return false;
            },
            onNetworkError: () => {
                dialog.value?.close();
                deleteError.value =
                    'The network request failed. Refresh the page before trying again.';
                nextTick(() => errorHeading.value?.focus());
                return false;
            },
            onFinish: () => {
                deleting.value = false;
            },
        },
    );
}
</script>
