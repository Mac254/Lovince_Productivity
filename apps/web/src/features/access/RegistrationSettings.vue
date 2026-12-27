<script setup lang="ts">
import { api, errorMessage } from '@focus/api-client';
import { REGISTRATION_MODES, type RegistrationMode } from '@focus/types';
import { registrationHelp, registrationLabels } from './labels';

const toast = useToast();
const { data, error, run } = useAsync((signal) => api.access.registration({ signal }));
const options = REGISTRATION_MODES.map((value) => ({ value, label: registrationLabels[value] }));

async function change(mode: RegistrationMode): Promise<void> {
    const before = data.value;
    if (mode === before) return;
    data.value = mode;
    try {
        data.value = await api.access.setRegistration(mode);
        toast.success('Sign-ups updated');
    } catch (e) {
        data.value = before;
        toast.error(errorMessage(e));
    }
}

onMounted(run);
</script>

<template>
    <ErrorState v-if="error" :message="error" @retry="run" />
    <Skeleton v-else-if="!data" class="h-40" />
    <SettingsSection v-else id="sign-ups" title="Sign-ups" icon="user-add" description="Who can create an account.">
        <SettingRow label="New accounts" :description="registrationHelp[data]">
            <SegmentedControl
                :model-value="data"
                label="New accounts"
                :options="options"
                @update:model-value="change"
            />
        </SettingRow>
    </SettingsSection>
</template>
