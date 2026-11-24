<template>
    You need to be verified first to see this page.
    <Link
        :href="route('verification.send')"
        class="cursor-pointer rounded-md text-primary underline underline-offset-2 hover:text-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
        method="post"
        as="button"
        >Resend</Link
    >
    the verification email.
</template>

<script setup>
import { Link } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
</script>
