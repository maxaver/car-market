<template>
    <div
        class="relative left-1/2 w-screen -translate-x-1/2"
        :class="{ '-mt-4': !page.props.flash.success }"
    >
        <Head title="Find Your Next Vehicle" />
        <section
            class="relative flex flex-col bg-surface xl:block xl:min-h-[min(40vw,580px)]"
        >
            <picture
                class="order-2 block h-56 overflow-hidden sm:h-80 xl:absolute xl:inset-0 xl:h-full"
            >
                <img
                    :src="roadWebp"
                    alt=""
                    width="1977"
                    height="795"
                    fetchpriority="high"
                    class="h-full w-full object-cover object-[65%_center] lg:object-[65%_75%] xl:object-[65%_center]"
                />
            </picture>
            <div
                aria-hidden="true"
                class="pointer-events-none absolute inset-0 hidden bg-gradient-to-r from-white/25 via-white/5 to-transparent xl:block"
            ></div>
            <div
                class="relative order-1 mx-auto w-full max-w-7xl px-4 pt-8 pb-8 sm:px-6 lg:px-8 xl:pt-24 xl:pb-24"
            >
                <div class="max-w-2xl">
                    <h1
                        class="text-4xl leading-[1.08] font-bold tracking-tight text-foreground sm:text-5xl xl:text-[clamp(3rem,4.4vw,4.5rem)]"
                    >
                        Find your next car.
                    </h1>
                    <p
                        class="mt-4 max-w-xl text-lg leading-relaxed text-foreground sm:text-xl xl:text-2xl"
                    >
                        Browse cars for sale, explore vehicle details and make
                        an offer when you find the right one.
                    </p>
                    <div class="mt-7 flex flex-col gap-3 sm:flex-row">
                        <Link
                            :href="route('car.index')"
                            class="inline-flex min-h-12 items-center justify-center gap-5 rounded-md bg-primary px-7 py-3 text-base font-semibold text-white hover:bg-primary-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus xl:min-h-14 xl:px-9 xl:text-lg"
                        >
                            Browse cars <span aria-hidden="true">→</span>
                        </Link>
                        <Link
                            :href="sellUrl"
                            class="inline-flex min-h-12 items-center justify-center gap-5 rounded-md border border-foreground bg-surface px-7 py-3 text-base font-semibold text-foreground hover:bg-canvas focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus xl:min-h-14 xl:px-9 xl:text-lg"
                        >
                            Sell your car <span aria-hidden="true">→</span>
                        </Link>
                    </div>
                </div>
            </div>
        </section>

        <section
            aria-labelledby="buying-selling"
            class="bg-surface px-4 py-10 sm:px-6 lg:px-8 lg:py-12"
        >
            <div class="mx-auto max-w-4xl">
                <h2
                    id="buying-selling"
                    class="text-3xl font-bold tracking-tight text-foreground lg:text-center lg:text-[2.5rem]"
                >
                    Buying or selling?
                </h2>
                <div class="mt-8 grid gap-7 sm:grid-cols-2 sm:gap-0">
                    <div class="sm:pr-10">
                        <h3
                            class="text-xl font-semibold text-foreground lg:font-bold"
                        >
                            Find your next vehicle
                        </h3>
                        <p class="mt-2 leading-relaxed text-foreground">
                            Explore available cars and make an offer with a
                            verified account.
                        </p>
                    </div>
                    <div class="sm:border-l sm:border-border sm:pl-10">
                        <h3
                            class="text-xl font-semibold text-foreground lg:font-bold"
                        >
                            List your own car
                        </h3>
                        <p class="mt-2 leading-relaxed text-foreground">
                            {{ sellerDescription }}
                        </p>
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>

<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import roadWebp from '../../images/open-road.webp';

const page = usePage();
const user = computed(() => page.props.auth.user);
const sellUrl = computed(() =>
    !user.value
        ? route('user-account.create')
        : user.value.email_verified_at
          ? route('seller.car.create')
          : route('verification.notice'),
);
const sellerDescription = computed(() =>
    !user.value
        ? 'Create an account, verify your email and publish your vehicle listing.'
        : user.value.email_verified_at
          ? 'Create and publish your vehicle listing.'
          : 'Verify your email to publish your vehicle listing.',
);
</script>
