<template>
    <div class="border border-gray-800 rounded-md p-4 shadow-sm text-gray-300">
        <div class="text-white font-medium">
            <slot name="header" />
        </div>
        <slot />
    </div>
</template>
