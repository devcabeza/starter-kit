// Automatic background sync trigger (headless, no UI)
const triggerAutoSync = () => {
    if (!navigator.onLine) {
        return;
    }

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    if (!csrfToken) {
        return;
    }

    fetch('/sync/auto', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Accept': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
        },
    }).catch(() => {});
};

// Global Online/Offline Event Dispatcher & Auto-Sync
window.addEventListener('offline', () => {
    window.dispatchEvent(new CustomEvent('app:network-offline', { detail: { isOnline: false } }));
});

window.addEventListener('online', () => {
    window.dispatchEvent(new CustomEvent('app:network-online', { detail: { isOnline: true } }));
    triggerAutoSync();
});

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', triggerAutoSync, { once: true });
} else {
    triggerAutoSync();
}
