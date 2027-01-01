import { api, errorMessage } from '@focus/api-client';
import type { ManagedUser, UserWithPassword } from '@focus/types';
import type { MenuItem } from '@focus/ui';

export function useUserActions(changed: () => void, options: { withView?: boolean } = {}) {
    const auth = useAuthStore();
    const router = useRouter();
    const toast = useToast();

    const formOpen = ref(false);
    const editing = ref<ManagedUser | null>(null);
    const suspending = ref<ManagedUser | null>(null);
    const resetting = ref<ManagedUser | null>(null);
    const deleting = ref<ManagedUser | null>(null);
    const issued = ref<UserWithPassword | null>(null);
    const busy = ref(false);

    function edit(user: ManagedUser | null): void {
        editing.value = user;
        formOpen.value = true;
    }

    async function act(work: () => Promise<unknown>, done?: string): Promise<void> {
        busy.value = true;
        try {
            await work();
            if (done) toast.success(done);
        } catch (e) {
            toast.error(errorMessage(e));
        } finally {
            busy.value = false;
            suspending.value = null;
            resetting.value = null;
            changed();
        }
    }

    const canApprove = (user: ManagedUser) =>
        user.status === 'pending' && user.manageable && auth.can('access.suspend_users');
    const approve = (user: ManagedUser) =>
        act(() => api.access.setStatus(user.id, 'active'), `${user.name} can sign in now`);
    const restore = (user: ManagedUser) =>
        act(() => api.access.setStatus(user.id, 'active'), `${user.name} has access again`);
    const suspend = (user: ManagedUser) =>
        act(() => api.access.setStatus(user.id, 'suspended'), `${user.name} is suspended`);
    const signOutUser = (user: ManagedUser) =>
        act(() => api.access.signOutUser(user.id), `${user.name} is signed out everywhere`);
    const resetPassword = (user: ManagedUser) =>
        act(async () => {
            issued.value = await api.access.resetPassword(user.id);
        });

    const canEdit = (user: ManagedUser) => user.manageable && auth.can('access.update_users');

    function menu(user: ManagedUser): MenuItem[] {
        const view: MenuItem[] =
            options.withView === false
                ? []
                : [
                      {
                          label: 'View',
                          icon: 'eye',
                          onSelect: () => void router.push({ name: 'user-detail', params: { id: user.id } }),
                      },
                  ];
        if (!user.manageable) return view;
        const items: (MenuItem & { needs: string; when?: boolean })[] = [
            {
                label: 'Edit',
                icon: 'edit',
                needs: 'access.update_users',
                when: options.withView !== false,
                onSelect: () => edit(user),
            },
            {
                label: 'Reset password',
                icon: 'key',
                needs: 'access.reset_passwords',
                when: user.status !== 'pending',
                onSelect: () => (resetting.value = user),
            },
            {
                label: 'Sign out everywhere',
                icon: 'logout',
                needs: 'access.suspend_users',
                when: user.status === 'active',
                onSelect: () => void signOutUser(user),
            },
            {
                label: 'Suspend',
                icon: 'forbidden',
                needs: 'access.suspend_users',
                when: user.status === 'active',
                onSelect: () => (suspending.value = user),
            },
            {
                label: 'Restore access',
                icon: 'undo',
                needs: 'access.suspend_users',
                when: user.status === 'suspended',
                onSelect: () => void restore(user),
            },
            {
                label: 'Delete account',
                icon: 'trash',
                destructive: true,
                needs: 'access.delete_users',
                onSelect: () => (deleting.value = user),
            },
        ];
        return [...view, ...items.filter((item) => auth.can(item.needs) && item.when !== false)];
    }

    return reactive({
        formOpen,
        editing,
        suspending,
        resetting,
        deleting,
        issued,
        busy,
        edit,
        canApprove,
        canEdit,
        approve,
        suspend,
        resetPassword,
        menu,
    });
}

export type UserActions = ReturnType<typeof useUserActions>;
