<template>
    <div class="flex gap-1">
        <template v-for="(link, index) in links" :key="index">
            <Link
                v-if="link.url"
                class="rounded-md px-4 py-2 hover:bg-gray-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                :href="link.url"
                :aria-current="link.active ? 'page' : undefined"
                :class="{
                    'bg-primary text-white hover:bg-primary-hover': link.active,
                }"
                v-html="link.label"
            />
            <span
                v-else
                class="rounded-md px-4 py-2 text-muted"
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
