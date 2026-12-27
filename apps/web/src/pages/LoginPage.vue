<script setup lang="ts">
import { api, errorMessage, isApiError } from '@focus/api-client';
import type { RegistrationMode } from '@focus/types';
import { safeRedirect } from '@/lib/redirect';

const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

const form = reactive({ email: '', password: '', remember: true });
const errors = ref<Record<string, string>>({});
const formError = ref<string | null>(null);
const submitting = ref(false);
const registration = ref<RegistrationMode | null>(null);

onMounted(async () => {
    registration.value = await api.auth.registration().catch(() => null);
});

async function submit(): Promise<void> {
    errors.value = {};
    formError.value = null;
    if (!form.email.trim()) errors.value.email = 'Enter your email address.';
    if (!form.password) errors.value.password = 'Enter your password.';
    if (Object.keys(errors.value).length) return;

    submitting.value = true;
    try {
        await auth.login({ email: form.email.trim(), password: form.password, remember: form.remember });
        form.password = '';
        if (auth.changedAccount) window.location.replace('/');
        else await router.replace(safeRedirect(route.query.redirect));
    } catch (e) {
        formError.value =
            isApiError(e) && e.kind === 'forbidden'
                ? 'Sign in from the LovinceTracker web app.'
                : errorMessage(e, 'Sign-in failed. Please try again.');
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <AuthFrame title="Welcome back" description="Sign in to your private workspace." icon="lock" :error="formError">
        <form class="mt-8 flex flex-col gap-6" novalidate @submit.prevent="submit">
            <Input
                id="email"
                v-model="form.email"
                type="email"
                label="Email"
                autocomplete="username"
                inputmode="email"
                required
                :error="errors.email"
            />
            <Input
                id="password"
                v-model="form.password"
                type="password"
                label="Password"
                autocomplete="current-password"
                required
                :error="errors.password"
            />
            <Checkbox id="remember" v-model="form.remember" label="Keep me signed in on this device until I sign out" />
            <Button type="submit" :loading="submitting" icon-end="arrow-right" class="w-full">Sign in</Button>
        </form>
        <template v-if="registration" #footer>
            <template v-if="registration === 'closed'">No account yet? Ask an administrator for one.</template>
            <template v-else>
                No account yet?
                <RouterLink :to="{ name: 'register' }" class="font-semibold text-fg underline">Create one</RouterLink>
            </template>
        </template>
    </AuthFrame>
</template>
