<template>
    <nav aria-label="Catalogue pagination">
        <div class="flex flex-wrap justify-center gap-2">
            <template v-for="(link, index) in links" :key="index">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    :aria-label="labelFor(link, index)"
                    :aria-current="link.active ? 'page' : undefined"
                    :class="
                        link.active
                            ? 'border-primary bg-primary text-white hover:bg-primary-hover'
                            : 'border-muted bg-surface text-foreground hover:bg-canvas'
                    "
                    class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-md border px-3 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                >
                    {{ textFor(link, index) }}
                </Link>
                <span
                    v-else
                    :aria-label="labelFor(link, index)"
                    :aria-disabled="
                        index === 0 || index === links.length - 1
                            ? 'true'
                            : undefined
                    "
                    class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-md border border-border px-3 text-muted"
                >
                    {{ textFor(link, index) }}
                </span>
            </template>
        </div>
    </nav>
</template>

<script setup>
import { Link } from '@inertiajs/vue3';
const props = defineProps({ links: { type: Array, required: true } });
const textFor = (link, index) =>
    index === 0
        ? 'Previous'
        : index === props.links.length - 1
          ? 'Next'
          : link.label;
const labelFor = (link, index) =>
    index === 0
        ? 'Previous page'
        : index === props.links.length - 1
          ? 'Next page'
          : link.label === '...'
            ? 'More pages'
            : `Page ${link.label}`;
</script>
