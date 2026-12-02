<template>
    <form ref="filterElement" class="mt-7" @submit.prevent="filter">
        <div class="flex flex-wrap items-end gap-3">
            <div
                class="grid w-full grid-cols-1 gap-3 min-[380px]:grid-cols-2 sm:w-auto"
            >
                <div>
                    <label for="price-from" class="label font-semibold"
                        >Minimum price</label
                    >
                    <input
                        id="price-from"
                        v-model="filterForm.priceFrom"
                        type="text"
                        inputmode="numeric"
                        placeholder="No minimum"
                        class="input min-h-11 sm:w-44"
                    />
                </div>
                <div>
                    <label for="price-to" class="label font-semibold"
                        >Maximum price</label
                    >
                    <input
                        id="price-to"
                        v-model="filterForm.priceTo"
                        type="text"
                        inputmode="numeric"
                        placeholder="No maximum"
                        class="input min-h-11 sm:w-44"
                    />
                </div>
            </div>
            <button type="submit" class="btn-primary min-h-11 px-4">
                Apply filters
            </button>
            <button
                type="button"
                class="btn-outline min-h-11 px-4"
                @click="clear"
            >
                Clear
            </button>
        </div>
    </form>
</template>

<script setup>
import { nextTick, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';

const props = defineProps({ filters: { type: Object, required: true } });
const filterElement = ref(null);
const filterForm = useForm({
    priceFrom: props.filters.priceFrom ?? null,
    priceTo: props.filters.priceTo ?? null,
});
watch(
    () => props.filters,
    (filters) => {
        filterForm.priceFrom = filters.priceFrom ?? null;
        filterForm.priceTo = filters.priceTo ?? null;
    },
);
const filter = () => {
    const focused = document.activeElement;
    const hadFocus = filterElement.value?.contains(focused);

    filterForm.get(route('car.index'), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: async () => {
            await nextTick();
            if (
                hadFocus &&
                document.hasFocus() &&
                (document.activeElement === document.body ||
                    document.activeElement === document.documentElement)
            ) {
                const target =
                    focused instanceof HTMLElement &&
                    focused.isConnected &&
                    !focused.matches(':disabled')
                        ? focused
                        : filterElement.value?.querySelector(
                              'button[type="submit"]',
                          );
                target?.focus({ preventScroll: true });
            }
        },
    });
};
const clear = () => {
    filterForm.priceFrom = null;
    filterForm.priceTo = null;
    filter();
};
</script>
