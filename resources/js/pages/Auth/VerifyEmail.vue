<template>
    <div class="mx-auto w-full max-w-2xl pt-6 pb-12 sm:pt-16">
        <Head title="Verify Your Email" />
        <section
            class="sm:rounded-xl sm:border sm:border-border sm:bg-surface sm:px-10 sm:py-12 sm:text-center"
        >
            <h1
                class="text-3xl font-bold tracking-tight text-foreground sm:text-4xl"
            >
                Verify your email
            </h1>
            <p class="mt-4 text-foreground">
                Check your inbox for the verification link<span v-if="email">
                    sent to <strong class="break-all">{{ email }}</strong></span
                >.
            </p>
            <p class="mt-4 text-foreground">
                If you can't find it, check your spam or junk folder.
            </p>
            <form class="mt-8" @submit.prevent="resend">
                <button
                    type="submit"
                    class="btn-primary min-h-12 w-full px-5 sm:w-auto"
                    :disabled="processing"
                >
                    {{ processing ? 'Sending…' : 'Resend verification email' }}
                </button>
                <p role="status" class="sr-only">
                    {{
                        processing
                            ? 'Sending verification email. Please wait.'
                            : ''
                    }}
                </p>
                <p v-if="failure" role="alert" class="mt-4 text-red-700">
                    {{ failure }}
                </p>
            </form>
        </section>
    </div>
</template>

<script setup>
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref } from 'vue';
import { route } from 'ziggy-js';

const page = usePage();
const email = computed(() => {
    const value = page.props.auth?.user?.email;
    return typeof value === 'string' ? value.trim() : '';
});
const form = useForm({});
const failure = ref('');
const starting = ref(false);
const processing = computed(() => starting.value || form.processing);
let disposed = false;
const send = () => {
    form.post(route('verification.send'), {
        preserveScroll: true,
        onError: () => {
            failure.value =
                'Unable to send the verification email. Please try again.';
        },
        onHttpException: (response) => {
            failure.value =
                response.status === 429
                    ? 'Too many requests. Please wait a moment and try again.'
                    : 'Unable to send the verification email. Please try again.';
            return false;
        },
        onNetworkError: () => {
            failure.value =
                'Unable to connect. Please check your connection and try again.';
            return false;
        },
    });
};
const resend = () => {
    if (processing.value) return;
    failure.value = '';
    if (page.props.flash?.success !== 'Verification link sent!') {
        send();
        return;
    }

    starting.value = true;
    router.replace({
        preserveState: true,
        preserveScroll: true,
        flash: (current) => current,
        props: (current) => ({
            ...current,
            flash: {
                ...current.flash,
                success:
                    current.flash?.success === 'Verification link sent!'
                        ? null
                        : current.flash?.success,
            },
        }),
        onFinish: () => {
            if (!disposed && page.component === 'Auth/VerifyEmail') send();
            starting.value = false;
        },
    });
};
onBeforeUnmount(() => {
    disposed = true;
});
</script>
