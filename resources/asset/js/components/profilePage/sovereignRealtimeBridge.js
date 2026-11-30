import Pusher from 'pusher-js';

/**
 * Shared Hybrid Realtime Client (Pusher primary + SovereignBroadcaster SSE failover).
 * Reference-counted singleton per (key, cluster) and per channel so multiple islands
 * on /profilePage share 1 WebSocket connection safely without premature disconnects.
 */
const singletonPool = new Map();

function getOrCreatePoolEntry(key, cluster, getCsrfToken) {
    const poolKey = `${String(key || '')}::${String(cluster || 'eu')}`;
    const existing = singletonPool.get(poolKey);
    if (existing) {
        existing.refCount += 1;
        return existing;
    }

    const channelMap = new Map();
    let pusherInstance = null;
    let usingSseFallback = false;

    const entryRecord = {
        poolKey,
        refCount: 1,
        channelMap,
        get pusherInstance() {
            return pusherInstance;
        },
        get usingSseFallback() {
            return usingSseFallback;
        },
        activateSseForChannel(channelName, channelEntry) {
            if (channelEntry.es || typeof window === 'undefined' || typeof EventSource === 'undefined') {
                return;
            }

            const connect = () => {
                if (!channelMap.has(channelName) || entryRecord.refCount <= 0) return;

                const url = new URL('/api/broadcasting/events', window.location.origin);
                url.searchParams.set('channel', channelName);
                if (channelEntry.lastEventId > 0) {
                    url.searchParams.set('last_event_id', String(channelEntry.lastEventId));
                } else {
                    url.searchParams.set('since_now', '1');
                }

                const es = new EventSource(url.toString(), { withCredentials: true });
                channelEntry.es = es;

                const attachListener = (eventName) => {
                    if (channelEntry.attachedEvents.has(eventName)) return;
                    channelEntry.attachedEvents.add(eventName);
                    es.addEventListener(eventName, (ev) => {
                        if (ev.lastEventId) {
                            const parsedId = parseInt(ev.lastEventId, 10);
                            if (!Number.isNaN(parsedId)) channelEntry.lastEventId = parsedId;
                        }
                        let payload = ev.data;
                        try {
                            payload = JSON.parse(ev.data);
                        } catch (_) {
                            // Keep raw string payload if not JSON
                        }
                        const cbs = channelEntry.events.get(eventName) || [];
                        cbs.forEach((cb) => {
                            try {
                                cb(payload);
                            } catch (err) {
                                console.warn(`[SovereignSSE] Handler error on ${eventName}:`, err);
                            }
                        });
                    });
                };

                channelEntry.events.forEach((_, eventName) => attachListener(eventName));
                channelEntry.attachListener = attachListener;

                es.onopen = () => {
                    channelEntry.reconnectAttempts = 0;
                };

                es.onerror = () => {
                    if (es.readyState === EventSource.CLOSED && entryRecord.refCount > 0 && channelMap.has(channelName)) {
                        channelEntry.es = null;
                        channelEntry.attachedEvents.clear();
                        channelEntry.reconnectAttempts = (channelEntry.reconnectAttempts || 0) + 1;
                        const delay = Math.min(1000 * Math.pow(1.5, channelEntry.reconnectAttempts), 15000);
                        setTimeout(connect, delay);
                    }
                };
            };

            connect();
        },
        destroy() {
            if (pusherInstance && typeof pusherInstance.disconnect === 'function') {
                try {
                    pusherInstance.disconnect();
                } catch (_) {}
            }
            channelMap.forEach((ch) => {
                if (ch.es) {
                    ch.es.close();
                    ch.es = null;
                }
            });
            channelMap.clear();
            singletonPool.delete(poolKey);
        },
    };

    const failoverToSse = (reason) => {
        if (usingSseFallback || entryRecord.refCount <= 0) return;
        usingSseFallback = true;
        console.warn(`[HybridRealtime] Failing over to SovereignBroadcaster SSE (${reason})`);
        channelMap.forEach((ch, channelName) => {
            entryRecord.activateSseForChannel(channelName, ch);
        });
    };

    if (key && cluster) {
        try {
            pusherInstance = new Pusher(key, {
                cluster,
                forceTLS: true,
                channelAuthorization: {
                    endpoint: '/pusher/auth',
                    headersProvider: () => ({
                        'X-CSRF-Token': getCsrfToken(),
                        'X-XSRF-TOKEN': getCsrfToken(),
                        'X-Requested-With': 'XMLHttpRequest',
                    }),
                },
            });

            if (pusherInstance.connection) {
                pusherInstance.connection.bind('error', () => failoverToSse('pusher connection error'));
                pusherInstance.connection.bind('unavailable', () => failoverToSse('pusher unavailable'));
                pusherInstance.connection.bind('failed', () => failoverToSse('pusher connection failed'));

                setTimeout(() => {
                    if (pusherInstance && pusherInstance.connection && pusherInstance.connection.state !== 'connected') {
                        failoverToSse('pusher connect timeout');
                    }
                }, 5000);
            }
        } catch (_) {
            failoverToSse('pusher init exception');
        }
    } else {
        usingSseFallback = true;
    }

    // Check server-side quota circuit-breaker (catches over-quota even when Pusher WebSocket stays connected)
    if (typeof fetch === 'function' && !usingSseFallback) {
        fetch('/api/broadcasting/status', {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        })
            .then((res) => (res.ok ? res.json() : null))
            .then((status) => {
                if (status && status.pusher_degraded) {
                    failoverToSse('pusher quota/outbound degraded');
                }
            })
            .catch(() => {});
    }

    singletonPool.set(poolKey, entryRecord);
    return entryRecord;
}

export function createHybridRealtimeClient({ key = '', cluster = 'eu', getCsrfToken = () => '' } = {}) {
    const pool = getOrCreatePoolEntry(key, cluster, getCsrfToken);
    const subscribedChannels = new Set();
    const localBindings = [];
    let localDisconnected = false;

    return {
        subscribe(channelName) {
            if (localDisconnected) {
                return { bind: () => {} };
            }

            let channelEntry = pool.channelMap.get(channelName);
            if (!channelEntry) {
                channelEntry = {
                    channelRefCount: 0,
                    events: new Map(),
                    attachedEvents: new Set(),
                    pusherChannel: pool.pusherInstance ? pool.pusherInstance.subscribe(channelName) : null,
                    es: null,
                    lastEventId: 0,
                    reconnectAttempts: 0,
                    attachListener: null,
                };
                pool.channelMap.set(channelName, channelEntry);

                if (pool.usingSseFallback) {
                    pool.activateSseForChannel(channelName, channelEntry);
                }
            }

            if (!subscribedChannels.has(channelName)) {
                subscribedChannels.add(channelName);
                channelEntry.channelRefCount += 1;
            }

            const proxy = {
                bind(eventName, callback) {
                    if (localDisconnected) return proxy;
                    if (!channelEntry.events.has(eventName)) {
                        channelEntry.events.set(eventName, []);
                    }
                    channelEntry.events.get(eventName).push(callback);
                    localBindings.push({ channelName, eventName, callback });

                    if (channelEntry.pusherChannel) {
                        channelEntry.pusherChannel.bind(eventName, callback);
                    }
                    if (pool.usingSseFallback && channelEntry.attachListener) {
                        channelEntry.attachListener(eventName);
                    }
                    return proxy;
                },
            };

            return proxy;
        },

        disconnect() {
            if (localDisconnected) return;
            localDisconnected = true;

            for (const { channelName, eventName, callback } of localBindings) {
                const ch = pool.channelMap.get(channelName);
                if (!ch) continue;
                const list = ch.events.get(eventName);
                if (Array.isArray(list)) {
                    const idx = list.indexOf(callback);
                    if (idx !== -1) list.splice(idx, 1);
                }
                if (ch.pusherChannel && typeof ch.pusherChannel.unbind === 'function') {
                    try {
                        ch.pusherChannel.unbind(eventName, callback);
                    } catch (_) {}
                }
            }
            localBindings.length = 0;

            for (const channelName of subscribedChannels) {
                const ch = pool.channelMap.get(channelName);
                if (!ch) continue;
                ch.channelRefCount = Math.max(0, ch.channelRefCount - 1);
                if (ch.channelRefCount === 0) {
                    if (ch.es) {
                        ch.es.close();
                        ch.es = null;
                    }
                    if (pool.pusherInstance && typeof pool.pusherInstance.unsubscribe === 'function') {
                        try {
                            pool.pusherInstance.unsubscribe(channelName);
                        } catch (_) {}
                    }
                    pool.channelMap.delete(channelName);
                }
            }
            subscribedChannels.clear();

            pool.refCount = Math.max(0, pool.refCount - 1);
            if (pool.refCount === 0) {
                pool.destroy();
            }
        },
    };
}
