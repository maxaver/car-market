<template>
    <div class="mx-auto w-full max-w-[480px] pt-6 pb-12 sm:pt-16">
        <Head title="Log In" />
        <h1
            class="text-3xl font-bold tracking-tight text-foreground sm:text-4xl"
        >
            Sign in
        </h1>
        <p class="mt-2 text-foreground">Welcome back to Car Market.</p>

        <form class="mt-8 space-y-5" novalidate @submit.prevent="login">
            <div>
                <label for="email" class="label font-semibold"
                    >Email <span>(required)</span></label
                >
                <input
                    id="email"
                    ref="emailInput"
                    v-model="form.email"
                    name="email"
                    type="email"
                    autocomplete="email"
                    required
                    class="input min-h-12"
                    :aria-invalid="form.errors.email ? 'true' : undefined"
                    :aria-describedby="
                        form.errors.email ? 'email-error' : undefined
                    "
                />
                <p
                    v-if="form.errors.email"
                    id="email-error"
                    class="input-error mt-1"
                >
                    {{ form.errors.email }}
                </p>
            </div>
            <div>
                <label for="password" class="label font-semibold"
                    >Password <span>(required)</span></label
                >
                <PasswordInput
                    id="password"
                    ref="passwordInput"
                    v-model="form.password"
                    label="password"
                    autocomplete="current-password"
                    :invalid="!!form.errors.password"
                    :described-by="form.errors.password ? 'password-error' : ''"
                />
                <p
                    v-if="form.errors.password"
                    id="password-error"
                    class="input-error mt-1"
                >
                    {{ form.errors.password }}
                </p>
            </div>
            <div>
                <button
                    class="btn-primary min-h-12 w-full"
                    type="submit"
                    :disabled="form.processing"
                >
                    {{ form.processing ? 'Signing in…' : 'Sign in' }}
                </button>
                <p role="status" class="sr-only">
                    {{ form.processing ? 'Signing in. Please wait.' : '' }}
                </p>
                <p class="mt-4 text-center">
                    New to Car Market?
                    <Link
                        :href="route('user-account.create')"
                        class="rounded-sm text-primary underline underline-offset-2 hover:text-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                        >Create an account</Link
                    >
                </p>
            </div>
        </form>
    </div>
</template>

<script setup>
import PasswordInput from '@/components/Auth/PasswordInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';
import { route } from 'ziggy-js';

const emailInput = ref(null);
const passwordInput = ref(null);
const form = useForm({ email: '', password: '' });
const login = () => {
    if (form.processing) return;
    form.post(route('login.store'), {
        onError: async (errors) => {
            await nextTick();
            if (errors.email) emailInput.value?.focus();
            else if (errors.password) passwordInput.value?.focus();
        },
    });
};
</script>
