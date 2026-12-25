<script setup lang="ts">
import { useFrame } from '@focus/motion';
import { useTemplateRef } from 'vue';
import Icon from '../../primitives/Icon/Icon.vue';

defineOptions({ inheritAttrs: false });
defineProps<{ src: string; frameClass?: string }>();

const frame = useTemplateRef<HTMLElement>('frame');
useFrame(frame);
</script>

<template>
    <span ref="frame" data-frame :class="frameClass">
        <img :src="src" v-bind="$attrs" />
        <span data-frame-fallback aria-hidden="true"><Icon name="image" size="md" /></span>
    </span>
</template>
