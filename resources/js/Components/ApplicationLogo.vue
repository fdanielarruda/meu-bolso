<script setup>
defineProps({
    iconOnly: { type: Boolean, default: false },
});
</script>

<template>
    <span class="flex items-center gap-3">
        <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-[#163d30] text-[#d9f27e]">
            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M4 7.5A2.5 2.5 0 0 1 6.5 5H20v14H6.5A2.5 2.5 0 0 1 4 16.5v-9Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" />
                <path d="M4.5 8H20M15.5 14h.01" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
            </svg>
        </span>
        <span v-if="!iconOnly" class="text-xl font-bold tracking-tight text-[#172a23]">meu<span class="text-[#66883d]">bolso</span></span>
    </span>
</template>
