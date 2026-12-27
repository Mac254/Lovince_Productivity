const KEY = 'focus.account';
let claimed: number | null = null;

function saved(): number | null {
    try {
        return Number(localStorage.getItem(KEY)) || null;
    } catch {
        return null;
    }
}

export function claimDevice(userId: number): { changedAccount: boolean } {
    const previous = saved() ?? claimed;
    claimed = userId;
    try {
        localStorage.setItem(KEY, String(userId));
    } catch {
        return { changedAccount: previous !== null && previous !== userId };
    }
    return { changedAccount: previous !== null && previous !== userId };
}

export function onAccountChangedElsewhere(currentUser: () => number | null, changed: () => void): void {
    window.addEventListener('storage', (event) => {
        const user = currentUser();
        if (event.key === KEY && event.newValue && user !== null && Number(event.newValue) !== user) changed();
    });
}
