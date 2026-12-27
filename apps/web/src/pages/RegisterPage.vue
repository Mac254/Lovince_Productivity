<script setup lang="ts">
import { api, errorMessage, isApiError } from '@focus/api-client';
import { LIMITS, type RegistrationMode } from '@focus/types';

const auth = useAuthStore();
const router = useRouter();

const form = reactive({ name: '', email: '', password: '', password_confirmation: '' });
const errors = ref<Record<string, string>>({});
const formError = ref<string | null>(null);
const submitting = ref(false);
const registration = ref<RegistrationMode | null>(null);
const waiting = ref(false);

onMounted(async () => {
    registration.value = await api.auth.registration().catch(() => null);
});

const description = computed(() => {
    if (waiting.value) return 'An administrator needs to approve it. After that, sign in with your email and password.';
    if (registration.value === 'closed') return 'Sign-ups are closed. Ask an administrator for an account.';
    if (registration.value === 'approval') return 'An administrator approves new accounts before the first sign-in.';
    return 'Your own private workspace. Nobody else can see what you write in it.';
});

function check(): Record<string, string> {
    const found: Record<string, string> = {};
    if (!form.name.trim()) found.name = 'Enter your name.';
    if (!form.email.trim()) found.email = 'Enter your email address.';
    if (!form.password) found.password = 'Choose a password.';
    else if (form.password !== form.password_confirmation) found.password_confirmation = 'The passwords don’t match.';
    return found;
}

async function submit(): Promise<void> {
    formError.value = null;
    errors.value = check();
    if (Object.keys(errors.value).length) return;

    submitting.value = true;
    try {
        const signedIn = await auth.register({ ...form, name: form.name.trim(), email: form.email.trim() });
        Object.assign(form, { password: '', password_confirmation: '' });
        if (!signedIn) waiting.value = true;
        else if (auth.changedAccount) window.location.replace('/');
        else await router.replace('/');
    } catch (e) {
        if (isApiError(e) && e.isValidation) errors.value = e.fieldErrors();
        else formError.value = errorMessage(e, 'Could not create your account. Please try again.');
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <AuthFrame
        :title="waiting ? 'Your account is waiting' : 'Create an account'"
        :description="description"
        :icon="waiting ? 'hourglass' : 'user-add'"
        :error="formError"
    >
        <form
            v-if="!waiting && registration !== 'closed'"
            class="mt-8 flex flex-col gap-6"
            novalidate
            @submit.prevent="submit"
        >
            <Input
                id="register-name"
                v-model="form.name"
                label="Name"
                autocomplete="name"
                required
                :maxlength="LIMITS.profileName"
                :error="errors.name"
            />
            <Input
                id="register-email"
                v-model="form.email"
                type="email"
                label="Email"
                autocomplete="username"
                inputmode="email"
                required
                :error="errors.email"
            />
            <Input
                id="register-password"
                v-model="form.password"
                type="password"
                label="Password"
                hint="At least 12 characters with upper and lower case letters and a number."
                autocomplete="new-password"
                required
                :error="errors.password"
            />
            <Input
                id="register-confirmation"
                v-model="form.password_confirmation"
                type="password"
                label="Repeat password"
                autocomplete="new-password"
                required
                :error="errors.password_confirmation"
            />
            <Button type="submit" :loading="submitting" icon-end="arrow-right" class="w-full">Create account</Button>
        </form>
        <template #footer>
            Already have an account?
            <RouterLink :to="{ name: 'login' }" class="font-semibold text-fg underline">Sign in</RouterLink>
        </template>
    </AuthFrame>
</template>
