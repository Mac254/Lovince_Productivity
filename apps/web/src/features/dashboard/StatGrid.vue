<script setup lang="ts">
defineProps<{ label: string }>();
</script>

<template>
    <section :aria-label="label" class="flex flex-wrap gap-4">
        <slot />
    </section>
</template>
