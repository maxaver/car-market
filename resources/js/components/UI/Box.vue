<template>
    <div
        class="rounded-md border border-border bg-surface p-4 text-foreground shadow-sm"
    >
        <div class="font-medium text-foreground">
            <slot name="header" />
        </div>
        <slot />
    </div>
</template>
