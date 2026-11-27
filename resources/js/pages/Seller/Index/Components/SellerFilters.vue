<template>
    <form class="mt-6 flex flex-wrap items-end gap-4" @submit.prevent>
        <div class="w-full sm:w-48">
            <label for="sort-by" class="mb-1 block text-sm font-semibold"
                >Sort by</label
            >
            <select id="sort-by" v-model="filterForm.by" class="input min-h-11">
                <option value="created_at">Date added</option>
                <option value="price">Price</option>
            </select>
        </div>
        <div class="w-full sm:w-48">
            <label for="sort-order" class="mb-1 block text-sm font-semibold"
                >Order</label
            >
            <select
                id="sort-order"
                v-model="filterForm.order"
                class="input min-h-11"
            >
                <option
                    v-for="option in sortOptions"
                    :key="option.value"
                    :value="option.value"
                >
                    {{ option.label }}
                </option>
            </select>
        </div>
        <div class="flex min-h-11 items-center gap-2">
            <input
                id="deleted"
                v-model="filterForm.deleted"
                type="checkbox"
                class="h-5 w-5 accent-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
            />
            <label for="deleted">Include deleted</label>
        </div>
    </form>
</template>

<script setup>
import { reactive, watch, computed, onUnmounted } from 'vue';
import { router } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import { debounce } from 'lodash-es';

const props = defineProps({ filters: Object });
const emit = defineEmits(['updating']);
const filterForm = reactive({
    deleted: props.filters.deleted ?? false,
    by: props.filters.by ?? 'created_at',
    order: props.filters.order ?? 'desc',
});
const sortOptions = computed(() =>
    filterForm.by === 'price'
        ? [
              { value: 'desc', label: 'Highest price first' },
              { value: 'asc', label: 'Lowest price first' },
          ]
        : [
              { value: 'desc', label: 'Newest first' },
              { value: 'asc', label: 'Oldest first' },
          ],
);
const visit = debounce(
    () =>
        router.get(route('seller.car.index'), filterForm, {
            preserveState: true,
            preserveScroll: true,
            onFinish: () => {
                Object.assign(filterForm, props.filters);
                emit('updating', false);
            },
        }),
    1000,
);
watch(filterForm, () => {
    if (
        filterForm.deleted === props.filters.deleted &&
        filterForm.by === props.filters.by &&
        filterForm.order === props.filters.order
    ) {
        visit.cancel();
        emit('updating', false);
    } else {
        emit('updating', true);
        visit();
    }
});
watch(
    () => props.filters,
    (filters) => {
        if (
            filterForm.deleted !== filters.deleted ||
            filterForm.by !== filters.by ||
            filterForm.order !== filters.order
        ) {
            visit.cancel();
            Object.assign(filterForm, filters);
        }
    },
    { deep: true },
);
onUnmounted(() => visit.cancel());
</script>
