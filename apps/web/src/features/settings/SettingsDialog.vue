<script setup lang="ts">
import AccountPage from '@/pages/AccountPage.vue';

const route = useRoute();
const router = useRouter();

const open = computed({
    get: () => typeof route.query.settings === 'string',
    set: (value: boolean) => {
        if (!value) void router.replace({ query: { ...route.query, settings: undefined } });
    },
});
</script>

<template>
    <Dialog v-model:open="open" title="Settings" size="lg" tall>
        <AccountPage v-if="open" modal />
    </Dialog>
</template>
