<template>
    <div class="rounded-md border border-gray-800 p-4 text-gray-300 shadow-sm">
        <div class="font-medium text-white">
            <slot name="header" />
        </div>
        <slot />
    </div>
</template>
