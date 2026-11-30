/**
 * Single-flight Profile Widgets Summary Client & IntersectionObserver Lazy Hydrator
 *
 * Eliminates the 8-request DOMContentLoaded AJAX waterfall on /profilePage by
 * sharing one memoized GET /api/profile/widgets-summary promise across widgets
 * and deferring below-the-fold widget hydration until scrolled near viewport.
 */

let summaryPromise = null;

export function getProfileWidgetsSummary(forceRefresh = false) {
    if (typeof window === 'undefined' || typeof fetch !== 'function') {
        return Promise.resolve(null);
    }
    if (!forceRefresh && summaryPromise) {
        return summaryPromise;
    }

    summaryPromise = fetch('/api/profile/widgets-summary', {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
    })
        .then((res) => (res.ok ? res.json() : null))
        .then((json) => (json && json.status === 'success' && json.data ? json.data : null))
        .catch(() => null);

    return summaryPromise;
}

export function resetProfileWidgetsSummaryCache() {
    summaryPromise = null;
}

export function observeWidgetVisible(el, callback, rootMargin = '200px 0px') {
    if (!el || typeof callback !== 'function') return;

    if (typeof IntersectionObserver !== 'function') {
        callback();
        return;
    }

    const observer = new IntersectionObserver(
        (entries) => {
            for (const entry of entries) {
                if (entry.isIntersecting) {
                    observer.disconnect();
                    callback();
                    break;
                }
            }
        },
        { rootMargin, threshold: 0.01 }
    );

    observer.observe(el);
}

if (typeof window !== 'undefined') {
    window.getProfileWidgetsSummary = getProfileWidgetsSummary;
    window.observeProfileWidgetVisible = observeWidgetVisible;
}
