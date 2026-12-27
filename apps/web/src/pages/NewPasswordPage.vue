<script setup lang="ts">
import { safeRedirect } from '@/lib/redirect';

const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const signingOut = ref(false);

const { fields, errors, saving, save } = usePasswordForm(async () => {
    await auth.refresh();
    await router.replace(safeRedirect(route.query.redirect));
});

async function signOut(): Promise<void> {
    signingOut.value = true;
    try {
        await auth.logout();
    } finally {
        await router.replace({ name: 'login' });
    }
}
</script>

<template>
    <AuthFrame
        title="Choose your password"
        description="You signed in with a temporary password. Choose your own to carry on."
        icon="key"
    >
        <form class="mt-8 flex flex-col gap-6" novalidate @submit.prevent="save">
            <Input
                id="temporary-password"
                v-model="fields.current_password"
                type="password"
                label="Temporary password"
                autocomplete="current-password"
                required
                :error="errors.current_password"
            />
            <Input
                id="own-password"
                v-model="fields.password"
                type="password"
                label="New password"
                hint="At least 12 characters with upper and lower case letters and a number."
                autocomplete="new-password"
                required
                :error="errors.password"
            />
            <Input
                id="own-password-confirmation"
                v-model="fields.password_confirmation"
                type="password"
                label="Repeat new password"
                autocomplete="new-password"
                required
                :error="errors.password_confirmation"
            />
            <Button type="submit" :loading="saving" class="w-full">Save password</Button>
            <Button variant="ghost" :loading="signingOut" class="w-full" @click="signOut">Sign out</Button>
        </form>
    </AuthFrame>
</template>
