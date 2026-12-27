<script setup lang="ts">
import { homePage } from '@/lib/navigation';

const auth = useAuthStore();
const preferences = usePreferencesStore();
const home = computed(() => homePage(preferences.prefs.startPage, auth.opens));
</script>

<template>
    <div class="flex flex-col gap-6">
        <PageHeader title="You don’t have access to this page" title-id="page-title" />
        <EmptyState
            icon="forbidden"
            title="Your role doesn’t include it"
            message="Ask an administrator if you need it. Nothing you’ve written was changed."
        >
            <Button variant="outline" :to="{ name: home }">Go to your start page</Button>
        </EmptyState>
    </div>
</template>
