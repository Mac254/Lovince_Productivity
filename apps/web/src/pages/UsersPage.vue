<script setup lang="ts">
import type { TabItem } from '@focus/ui';

type Section = 'people' | 'roles' | 'activity' | 'sign-ups';

const auth = useAuthStore();
const all: (TabItem<Section> & { needs: string })[] = [
    { value: 'people', label: 'People', icon: 'users', needs: 'access.view_users' },
    { value: 'roles', label: 'Roles', icon: 'shield-user', needs: 'access.view_users' },
    { value: 'activity', label: 'Activity', icon: 'history', needs: 'access.view_activity' },
    { value: 'sign-ups', label: 'Sign-ups', icon: 'user-add', needs: 'access.manage_registration' },
];
const tabs = all.filter((item) => auth.can(item.needs)).map(({ value, label, icon }) => ({ value, label, icon }));
const tab = useTabQuery(
    tabs.map((item) => item.value),
    tabs[0]?.value ?? 'people',
);
</script>

<template>
    <div class="flex flex-col gap-6">
        <PageHeader
            title="Users and access"
            title-id="page-title"
            description="Manage accounts and what each role can do. Nobody’s tasks, journal, money or chat can be opened from here."
        />
        <Tabs v-model="tab" label="Users and access" :tabs="tabs">
            <template #people><UserList v-if="tab === 'people'" /></template>
            <template #roles><RoleList v-if="tab === 'roles'" /></template>
            <template #activity><ActivityLog v-if="tab === 'activity'" /></template>
            <template #sign-ups><RegistrationSettings v-if="tab === 'sign-ups'" /></template>
        </Tabs>
    </div>
</template>
