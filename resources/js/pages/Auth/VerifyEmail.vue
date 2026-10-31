<template>
    You need to be verified first to see this page.
    <Link
        :href="route('verification.send')"
        class="text-green-500 rounded-md cursor-pointer"
        method="post"
        as="button"
        >Resend</Link
    >
    the verification email.
</template>

<script setup>
import { Link } from "@inertiajs/vue3";
import { route } from "ziggy-js";
</script>
