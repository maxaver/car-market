<template>
    <div class="flex gap-1">
        <template v-for="(link, index) in links" :key="index">
            <Link
                v-if="link.url"
                class="rounded-md px-4 py-2"
                :href="link.url"
                :class="{
                    'bg-indigo-800 text-gray-300': link.active,
                }"
                v-html="link.label"
            />
            <span
                v-else
                class="rounded-md px-4 py-2 text-gray-400"
                v-html="link.label"
            />
        </template>
    </div>
</template>

<script setup>
import { Link } from '@inertiajs/vue3';
defineProps({
    links: Array,
});
</script>
