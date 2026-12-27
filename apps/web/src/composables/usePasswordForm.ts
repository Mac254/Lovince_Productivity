import { api, errorMessage, isApiError } from '@focus/api-client';

export function usePasswordForm(changed: () => unknown) {
    const fields = reactive({ current_password: '', password: '', password_confirmation: '' });
    const errors = ref<Record<string, string>>({});
    const saving = ref(false);
    const toast = useToast();

    function clear(): void {
        Object.assign(fields, { current_password: '', password: '', password_confirmation: '' });
        errors.value = {};
    }

    async function save(): Promise<void> {
        errors.value = {};
        if (fields.password !== fields.password_confirmation) {
            errors.value.password_confirmation = 'The passwords don’t match.';
            return;
        }
        saving.value = true;
        try {
            await api.profile.changePassword({ ...fields });
            clear();
            toast.success('Password changed');
            await changed();
        } catch (e) {
            if (isApiError(e) && e.isValidation) errors.value = e.fieldErrors();
            else toast.error(errorMessage(e));
        } finally {
            saving.value = false;
        }
    }

    return { fields, errors, saving, clear, save };
}
