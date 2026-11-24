<template>
    <div class="text-left text-foreground md:text-center">
        Welcome to CarMarket!<br /><br />
    </div>
    <div v-if="!user" class="text-left text-foreground md:text-center">
        To see available cars for sale, click Cars For Sale on the navigation
        bar.<br /><br />
        To post your car for sale on CarMarket, or to make an offer for an
        existing car, please register for an account.<br />
    </div>
    <div v-else class="text-left text-foreground md:text-center">
        To post your car for sale on CarMarket, click +New Car on the navigation
        bar. To make an offer for an existing car, view the car, and click Make
        an Offer.<br />
    </div>
</template>

<script setup>
import { usePage } from '@inertiajs/vue3';
const page = usePage();
import { computed } from 'vue';
const user = computed(() => page.props.auth.user);
</script>
