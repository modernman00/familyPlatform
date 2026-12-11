/**
 * FamilyPlatform Advanced Service Worker
 * World-Class PWA Engine:
 * - Versioned Cache Management (Static, Dynamic, Images)
 * - Strict Network-Only Gate for Sensitive / FinTech / Auth Endpoints
 * - Stale-While-Revalidate for CSS/JS/Fonts
 * - Cache-First with LRU Expiration for Images
 * - Network-First with Offline Fallback (/offline.html) for HTML Pages
 * - Background Push Notification & Deep Link Handler
 * - Background Sync Integration
 * - Secure Cache Purge on Logout
 */

'use strict';

const SW_VERSION = 'build-6fa426bf'; // bumped to flush stale mobile PWA bundles and enforce strict logout cache purge
const STATIC_CACHE = `fp-static-${SW_VERSION}`;
const DYNAMIC_CACHE = `fp-dynamic-${SW_VERSION}`;
const IMAGE_CACHE = `fp-images-${SW_VERSION}`;
const MAX_IMAGE_CACHE_ENTRIES = 200;

// Core App Shell Files for Immediate Offline Availability
const PRECACHE_ASSETS = [
  '/offline.html',
  '/manifest.json',
  '/public/manifest-whispers.json',
  '/public/css/main.css',
  '/public/css/standards-v21.css',
  '/public/css/organogram.css',
  '/public/js/manifest.js',
  '/public/js/vendor.js',
  '/public/js/vendor/kinshiptree.js',
  '/public/js/pwa-notifications.js',
  '/public/img/favicon/android-chrome-192x192.png',
  '/public/img/favicon/android-chrome-512x512.png',
  '/public/img/favicon/apple-touch-icon.png',
  '/public/apple-touch-icon.png',
  '/apple-touch-icon.png',
  '/public/icon-192x192.png',
  '/icon-192x192.png',
  '/public/img/favicon/favicon-32x32.png',
  '/public/img/favicon/favicon-16x16.png',
  '/public/img/favicon/favicon.ico',
  '/favicon.ico',
  '/resources/images/avatarM.png',
  '/resources/images/avatarF.png'
];

/**
 * 1. Install Event: Precache App Shell & Skip Waiting
 */
self.addEventListener('install', (event) => {
  self.skipWaiting();
  event.waitUntil(
    caches.open(STATIC_CACHE).then((cache) => {
      console.log('[SW] Precaching Core App Shell');
      return cache.addAll(PRECACHE_ASSETS).catch((err) => {
        console.warn('[SW] Precache partial warning:', err);
      });
    })
  );
});

/**
 * 2. Activate Event: Claim Clients & Prune Outdated Caches
 */
self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) => {
      return Promise.all(
        keys.map((key) => {
          if (![STATIC_CACHE, DYNAMIC_CACHE, IMAGE_CACHE].includes(key)) {
            console.log(`[SW] Pruning Old Cache: ${key}`);
            return caches.delete(key);
          }
        })
      );
    }).then(() => self.clients.claim()).then(async () => {
      // Self-Healing PWA Rescue: Refresh any window clients stuck on offline.html
      try {
        const clientList = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        for (const client of clientList) {
          if (client.url && client.url.includes('offline.html')) {
            client.navigate('/?pwa_rescue=' + Date.now());
          } else {
            client.postMessage({ type: 'SW_ACTIVATED', version: SW_VERSION });
          }
        }
      } catch (_) {}
    })
  );
});

/**
 * Helper: Limit Cache Size (LRU Eviction)
 */
async function limitCacheSize(cacheName, maxEntries) {
  try {
    const cache = await caches.open(cacheName);
    const keys = await cache.keys();
    if (keys.length > maxEntries) {
      await cache.delete(keys[0]);
      limitCacheSize(cacheName, maxEntries);
    }
  } catch (err) {
    console.warn('[SW] Cache limit error:', err);
  }
}

/**
 * Web Share Target Level 2 IndexedDB Storage
 */
const PWA_SHARE_DB = 'FP_PWA_ShareTarget_DB';
const PWA_SHARE_STORE = 'shared_items';

function openPwaShareDB() {
  return new Promise((resolve, reject) => {
    const req = indexedDB.open(PWA_SHARE_DB, 1);
    req.onupgradeneeded = (e) => {
      const db = e.target.result;
      if (!db.objectStoreNames.contains(PWA_SHARE_STORE)) {
        db.createObjectStore(PWA_SHARE_STORE, { keyPath: 'id', autoIncrement: true });
      }
    };
    req.onsuccess = () => resolve(req.result);
    req.onerror = () => reject(req.error);
  });
}

async function saveSharedMediaToIndexedDB(item) {
  const db = await openPwaShareDB();
  return new Promise((resolve, reject) => {
    const tx = db.transaction(PWA_SHARE_STORE, 'readwrite');
    const store = tx.objectStore(PWA_SHARE_STORE);
    store.add(item);
    tx.oncomplete = () => resolve(true);
    tx.onerror = () => reject(tx.error);
  });
}

/**
 * 3. Fetch Event Routing Matrix
 */
self.addEventListener('fetch', (event) => {
  const { request } = event;
  const url = new URL(request.url);

  // Only http(s) requests are cacheable; browser-extension (chrome-extension:) and other
  // schemes make Cache.put() throw, so let the browser handle them natively.
  if (url.protocol !== 'http:' && url.protocol !== 'https:') {
    return;
  }

  // Web Share Target Level 2: Intercept OS gallery media share POST
  if (request.method === 'POST' && (url.pathname === '/share-target' || url.pathname === '/share-target/')) {
    event.respondWith((async () => {
      let networkFallbackRequest = null;
      try {
        networkFallbackRequest = event.request.clone();
      } catch (cloneErr) {
        return fetch(event.request);
      }

      try {
        const formData = await event.request.formData();
        const rawMediaFiles = formData.getAll('media');
        const mediaFiles = (rawMediaFiles || []).filter(
          (f) => f && typeof f.arrayBuffer === 'function' && f.size > 0
        );
        const title = String(formData.get('title') || '');
        const text = String(formData.get('text') || '');
        const shareUrl = String(formData.get('url') || '');

        const totalBytes = mediaFiles.reduce((sum, f) => sum + (Number(f.size) || 0), 0);
        const MAX_IDB_BYTES = 25 * 1024 * 1024;

        // Serialize File blobs to plain ArrayBuffer payloads so Android Chrome IndexedDB
        // never drops content:// URI handles across Service Worker -> Window contexts.
        if (mediaFiles.length > 0 && totalBytes <= MAX_IDB_BYTES) {
          const serializedFiles = [];
          for (const file of mediaFiles) {
            const buffer = await file.arrayBuffer();
            serializedFiles.push({
              name: file.name || 'shared-memory',
              type: file.type || '',
              lastModified: file.lastModified || Date.now(),
              buffer
            });
          }
          await saveSharedMediaToIndexedDB({
            mediaFiles: serializedFiles,
            title,
            text,
            url: shareUrl,
            timestamp: Date.now()
          });
          return Response.redirect('/profilePage?pwa_shared=1', 303);
        }

        // Fallback to server processing (large videos, text-only shares, or empty files)
        return fetch(networkFallbackRequest);
      } catch (err) {
        console.warn('[SW] Web Share Target formData parsing failed, falling back to server network:', err);
        return fetch(networkFallbackRequest || event.request).catch(() => Response.redirect('/profilePage?pwa_shared=1', 303));
      }
    })());
    return;
  }

  // Non-GET requests (POST, PUT, DELETE) are strictly Network-Only
  if (request.method !== 'GET') {
    return;
  }

  // Emergency PWA rescue parameter: bypass Service Worker completely for native recovery
  if (url.searchParams.has('pwa_rescue') || url.searchParams.has('pwa_bypass') || url.searchParams.has('pwa_retry')) {
    return;
  }

  // A. Strict Network-Only Gate for FinTech, Auth, Admin, CSRF & Private PII
  const isSensitiveEndpoint =
    url.pathname.startsWith('/api/wallet') ||
    url.pathname.startsWith('/api/transaction') ||
    url.pathname.startsWith('/api/memories') ||
    url.pathname.startsWith('/api/engagement') ||
    url.pathname.startsWith('/api/onboarding') ||
    url.pathname.startsWith('/api/claim-family-node') ||
    url.pathname.startsWith('/admin') ||
    url.pathname.startsWith('/login') ||
    url.pathname.startsWith('/register') ||
    url.pathname.startsWith('/auth') ||
    url.pathname.startsWith('/webauthn') ||
    url.pathname.startsWith('/signout') ||
    url.pathname.includes('/tests/clear-rate-limit') ||
    // Me-stickers are live images (same URL, new look after a studio save); the server
    // revalidates them by ETag, so a cache-first copy would show a stale avatar forever.
    url.pathname.startsWith('/api/emoji/avatar-sticker');

  if (
    isSensitiveEndpoint ||
    request.destination === 'video' ||
    request.destination === 'audio' ||
    url.pathname.startsWith('/resources/videos') ||
    url.pathname.startsWith('/public/storage/whispers/media/') ||
    url.pathname.startsWith('/public/audio/whispers/') ||
    request.headers.has('range')
  ) {
    // Direct browser networking for video streaming and sensitive endpoints
    return;
  }

  // B. Images & Avatars (including VSE Display P3 AVIF/WebP Ladders) -> Cache-First Strategy
  const hasImageExtension = /\.(png|jpg|jpeg|svg|webp|avif|gif|ico)$/i.test(url.pathname);
  const isImagePath =
    url.pathname.startsWith('/resources/images') ||
    url.pathname.startsWith('/media/posts') ||
    url.pathname.startsWith('/public/img') ||
    url.pathname.startsWith('/img') ||
    url.pathname.startsWith('/public/avatar');
  const isHtmlRoute =
    url.pathname === '/' ||
    url.pathname.toLowerCase().startsWith('/profilepage') ||
    url.pathname.toLowerCase().startsWith('/member/profilepage');

  const isImage = !isHtmlRoute && (request.destination === 'image' || isImagePath || hasImageExtension);

  if (isImage) {
    event.respondWith(cacheFirstStrategy(request, IMAGE_CACHE, MAX_IMAGE_CACHE_ENTRIES));
    return;
  }

  // C. Static CSS, JS & Web Fonts -> Stale-While-Revalidate Strategy
  const isStaticAsset =
    !isHtmlRoute && (
      request.destination === 'style' ||
      request.destination === 'script' ||
      request.destination === 'font' ||
      url.hostname.includes('fonts.googleapis.com') ||
      url.hostname.includes('fonts.gstatic.com') ||
      url.hostname.includes('kit.fontawesome.com') ||
      url.hostname.includes('cdn.jsdelivr.net') ||
      /\.(css|js|woff2?|ttf|eot)$/i.test(url.pathname)
    );

  if (isStaticAsset) {
    event.respondWith(staleWhileRevalidateStrategy(request, STATIC_CACHE));
    return;
  }

  // D. HTML Document Pages & Feeds -> Direct Native Browser Networking when Online
  if (request.mode === 'navigate' || request.headers.get('accept')?.includes('text/html') || isHtmlRoute) {
    // If online, bypass Service Worker navigation interception to allow pure native browser networking.
    // This completely eliminates any possibility of Service Worker fetch failures, redirect TypeErrors, or timeout drops!
    if (self.navigator && self.navigator.onLine !== false) {
      return;
    }
    event.respondWith(networkFirstWithFallback(request));
    return;
  }

  // Default: When online, let the browser handle dynamic/API requests natively; when offline, return cached or valid Response
  if (self.navigator && self.navigator.onLine !== false) {
    return;
  }
  event.respondWith(
    fetch(request)
      .then((res) => (res instanceof Response ? res : new Response('', { status: 504, statusText: 'Offline' })))
      .catch(async () => {
        const cached = await caches.match(request);
        return cached instanceof Response
          ? cached
          : new Response(JSON.stringify({ status: 'error', message: 'Offline' }), {
              status: 503,
              statusText: 'Service Unavailable',
              headers: { 'Content-Type': 'application/json' }
            });
      })
  );
});

/**
 * Strategy: Cache-First with Expiration
 */
async function cacheFirstStrategy(request, cacheName, maxEntries = 60) {
  try {
    const cachedResponse = await caches.match(request);
    if (cachedResponse instanceof Response) {
      return cachedResponse;
    }

    const networkResponse = await fetch(request);
    if (networkResponse instanceof Response && networkResponse.status === 200) {
      const contentType = networkResponse.headers.get('content-type') || '';
      if (!contentType.includes('text/html')) {
        const cache = await caches.open(cacheName);
        cache.put(request, networkResponse.clone());
        limitCacheSize(cacheName, maxEntries);
      }
    }
    if (networkResponse instanceof Response) {
      return networkResponse;
    }
  } catch (err) {
    // If image fails and not in cache, fallback to default avatar for avatar requests
    if (request.url.includes('avatar') || request.url.includes('profile')) {
      const fallback = await caches.match('/resources/images/avatarM.png');
      if (fallback instanceof Response) return fallback;
    }
  }
  return new Response('', { status: 404, statusText: 'Not Found' });
}

/**
 * Strategy: Stale-While-Revalidate
 */
async function staleWhileRevalidateStrategy(request, cacheName) {
  try {
    const cache = await caches.open(cacheName);
    const cachedResponse = await cache.match(request);
    const reqUrl = new URL(request.url);
    const isLocalBundle =
      reqUrl.origin === self.location.origin &&
      (reqUrl.pathname.startsWith('/public/js/') || reqUrl.pathname.startsWith('/public/css/'));

    const fetchPromise = fetch(request)
      .then((networkResponse) => {
        if (networkResponse instanceof Response && networkResponse.status === 200) {
          cache.put(request, networkResponse.clone());
        }
        return networkResponse instanceof Response
          ? networkResponse
          : (cachedResponse instanceof Response ? cachedResponse : new Response('', { status: 504, statusText: 'Offline' }));
      })
      .catch(() => (cachedResponse instanceof Response ? cachedResponse : new Response('', { status: 504, statusText: 'Offline' })));

    // Always prefer fresh network response for local /public/js/ and /public/css/ bundles when online
    if (isLocalBundle && (!self.navigator || self.navigator.onLine !== false)) {
      return fetchPromise;
    }

    return cachedResponse instanceof Response ? cachedResponse : fetchPromise;
  } catch (err) {
    return new Response('', { status: 504, statusText: 'Offline' });
  }
}

// Helper: 3000ms Timeout Promise Race (Safari & Weak Mobile Network White Screen Protection)
function fetchWithTimeout(request, timeoutMs = 12000) {
  return new Promise((resolve, reject) => {
    const timer = setTimeout(() => {
      reject(new Error('[SW] Navigation network timeout (3000ms threshold) exceeded'));
    }, timeoutMs);

    fetch(request)
      .then((response) => {
        clearTimeout(timer);
        resolve(response);
      })
      .catch((err) => {
        clearTimeout(timer);
        reject(err);
      });
  });
}

/**
 * Reset internal 'redirected: true' flag to prevent FetchEvent TypeError
 * on navigation requests where request.redirect is 'manual' (W3C Fetch Spec).
 */
async function cleanRedirect(response) {
  if (!response.redirected) {
    return response;
  }
  const cloned = response.clone();
  const body = await cloned.blob();
  const headers = new Headers(cloned.headers);
  return new Response(body, {
    headers: headers,
    status: cloned.status,
    statusText: cloned.statusText,
  });
}

/**
 * Strategy: Network-First with /offline.html Fallback & 3000ms Navigation Timeout Race
 */
async function networkFirstWithFallback(request) {
  try {
    const networkResponse = await fetchWithTimeout(request, 2500);

    // If response was redirected (e.g. 302 /profilePage -> /login), clean it
    // so the browser does not reject event.respondWith() with a TypeError
    if (networkResponse && networkResponse.redirected) {
      return await cleanRedirect(networkResponse);
    }

    if (networkResponse && (networkResponse.status === 200 || networkResponse.type === 'opaqueredirect')) {
      try {
        const cache = await caches.open(DYNAMIC_CACHE);
        cache.put(request, networkResponse.clone());
      } catch (_) {}
    }
    return networkResponse;
  } catch (err) {
    console.warn('[SW] Navigation fetch failed, falling back to cache/offline:', err);
    const cachedResponse = await caches.match(request);
    if (cachedResponse) {
      return cachedResponse;
    }
    const offlinePage = await caches.match('/offline.html') || await caches.match('/public/offline.html');
    return offlinePage || new Response('<h1>Offline</h1><p>Please check your connection.</p>', {
      status: 503,
      headers: { 'Content-Type': 'text/html' }
    });
  }
}

/**
 * 4. Web Push & PWA Real-Time Sync Engine
 */
let syncBroadcastChannel = null;
try {
  if (typeof BroadcastChannel !== 'undefined') {
    syncBroadcastChannel = new BroadcastChannel('fp_notification_sync');
  }
} catch (err) {
  console.warn('[SW] BroadcastChannel not supported in this environment');
}

self.addEventListener('push', (event) => {
  let data = {
    title: 'FamilyPlatform',
    body: 'You have a new update.',
    icon: '/public/img/favicon/android-chrome-192x192.png',
    badge: '/public/img/favicon/favicon-32x32.png',
    url: '/profilePage',
    tag: 'family-notification',
    badgeCount: null,
    isSilent: false,
    syncAction: null,
    targetNotificationId: null
  };

  if (event.data) {
    try {
      const payload = event.data.json();
      const inner = (payload && typeof payload === 'object') ? (payload.notification || payload.data || {}) : {};
      data = { ...data, ...payload, ...inner };
    } catch (e) {
      data.body = event.data.text();
    }
  }

  // Defensive String Coercion: Prevent any [object Object] rendering
  const safeExtractString = (val, fallback) => {
    if (typeof val === 'string' && val.trim() !== '') return val;
    if (val && typeof val === 'object') {
      if (typeof val.body === 'string' && val.body.trim() !== '') return val.body;
      if (typeof val.message === 'string' && val.message.trim() !== '') return val.message;
      if (typeof val.title === 'string' && val.title.trim() !== '') return val.title;
      if (typeof val.content === 'string' && val.content.trim() !== '') return val.content;
      try { return JSON.stringify(val); } catch (e) {}
    }
    return fallback;
  };

  const notificationTitle = safeExtractString(data.title, 'FamilyPlatform Live Alert 🔔');
  const notificationBody = safeExtractString(data.body, 'You have a new update.');

  // A. Cross-Device Dismissal Sync Event
  if (data.syncAction === 'CLOSE_NOTIFICATION') {
    event.waitUntil(
      Promise.all([
        self.registration.getNotifications().then((notifications) => {
          notifications.forEach((n) => {
            if (
              (data.targetNotificationId && n.data?.id === data.targetNotificationId) ||
              (data.tag && n.tag === data.tag)
            ) {
              n.close();
            }
          });
        }),
        'setAppBadge' in navigator && typeof data.badgeCount === 'number'
          ? (data.badgeCount > 0 ? navigator.setAppBadge(data.badgeCount) : navigator.clearAppBadge())
          : Promise.resolve()
      ])
    );
    return;
  }

  const pushPromises = [];

  // B. Web Badging API Sync (iOS 16.4+ Standalone & Android PWA)
  if ('setAppBadge' in navigator) {
    let count = null;
    if (typeof data.badgeCount === 'number') {
      count = Math.max(0, Math.floor(data.badgeCount));
    } else if (data.badgeCount !== null && data.badgeCount !== undefined && !isNaN(parseInt(data.badgeCount, 10))) {
      count = Math.max(0, parseInt(data.badgeCount, 10));
    }

    if (count !== null) {
      pushPromises.push(
        count > 0 
          ? navigator.setAppBadge(count).catch(() => {}) 
          : navigator.clearAppBadge().catch(() => {})
      );
    } else {
      pushPromises.push(navigator.setAppBadge(1).catch(() => {}));
    }
  }

  // C. Unconditional OS Notification Dispatch (ExecMind / Tier-1 PWA Gold Standard)
  const resolvedTag = (typeof data.tag === 'string' && data.tag) ? data.tag : 'family-alert';
  const isWhisper = resolvedTag.startsWith('whisper_') || data.category === 'kin_whisper';
  const resolvedUrl = (typeof data.url === 'string' && data.url) ? data.url : (isWhisper ? '/kin-whispers' : '/profilePage');
  const resolvedThreadId = data.thread_id || (data.metadata && data.metadata.thread_id) || (resolvedTag.startsWith('whisper_') ? resolvedTag.slice('whisper_'.length) : null);

  const options = {
    body: notificationBody,
    icon: (typeof data.icon === 'string' && data.icon) ? data.icon : '/public/img/favicon/android-chrome-192x192.png',
    badge: (typeof data.badge === 'string' && data.badge) ? data.badge : '/public/img/favicon/favicon-32x32.png',
    tag: resolvedTag,
    renotify: true,
    data: {
      id: data.targetNotificationId || data.id,
      url: resolvedUrl,
      tag: resolvedTag,
      category: data.category || (isWhisper ? 'kin_whisper' : 'general'),
      thread_id: resolvedThreadId
    },
    vibrate: data.isSilent ? [] : (isWhisper ? [60, 40, 60] : [100, 50, 100]),
    silent: !!data.isSilent,
    actions: isWhisper
      ? [
          { action: 'open', title: 'Reply in Whispers' },
          { action: 'mark_read', title: 'Mark as Read' }
        ]
      : [
          { action: 'open', title: 'Open' },
          { action: 'mark_read', title: 'Mark as Read' }
        ]
  };

  pushPromises.push(self.registration.showNotification(notificationTitle, options));

  // D. Broadcast to all open client windows (for live in-app toasts & bell counter updates)
  const broadcastPayload = {
    ...data,
    tag: resolvedTag,
    url: resolvedUrl,
    thread_id: resolvedThreadId,
    title: notificationTitle,
    body: notificationBody
  };

  pushPromises.push(
    clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clientList) => {
      if (syncBroadcastChannel) {
        syncBroadcastChannel.postMessage({
          type: 'ON_APP_NOTIFICATION',
          payload: broadcastPayload
        });
      }
      clientList.forEach((client) => {
        client.postMessage({
          type: 'ON_APP_NOTIFICATION',
          payload: broadcastPayload
        });
      });
    }).catch(() => {})
  );

  event.waitUntil(Promise.all(pushPromises));
});

/**
 * 5. Notification Click & Deep Link Router
 */
self.addEventListener('notificationclick', (event) => {
  event.notification.close();

  const action = event.action;
  const notifData = event.notification.data || {};
  const targetUrl = notifData.url || '/profilePage';

  // Mark as read action button clicked directly from OS notification
  if (action === 'mark_read') {
    if (notifData.id) {
      event.waitUntil(
        fetch(`/api/notifications/read/${encodeURIComponent(notifData.id)}`, {
          method: 'PUT',
          headers: { 'Content-Type': 'application/json' }
        }).then(() => {
          if ('clearAppBadge' in navigator) navigator.clearAppBadge();
        }).catch(() => {})
      );
    }
    return;
  }

  // Default / 'open' action: Bring PWA to focus or open new standalone window
  const clickPromises = [];
  if ('clearAppBadge' in navigator) {
    clickPromises.push(navigator.clearAppBadge().catch(() => {}));
  }

  clickPromises.push(
    clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clientList) => {
      const isWhisperTarget = (typeof targetUrl === 'string' && targetUrl.includes('/kin-whispers')) ||
        String(notifData.tag || '').startsWith('whisper_');
      const originClients = clientList.filter((client) => client.url && client.url.includes(self.location.origin) && 'focus' in client);
      const preferredClient = (isWhisperTarget
        ? originClients.find((client) => client.url.includes('/kin-whispers'))
        : null) || originClients[0] || null;

      if (preferredClient) {
        if ('navigate' in preferredClient) {
          preferredClient.navigate(targetUrl);
        }
        preferredClient.postMessage({
          type: 'NOTIFICATION_CLICKED',
          payload: notifData
        });
        if (syncBroadcastChannel) {
          syncBroadcastChannel.postMessage({
            type: 'NOTIFICATION_CLICKED',
            payload: notifData
          });
        }
        return preferredClient.focus();
      }
      if (clients.openWindow) {
        return clients.openWindow(targetUrl);
      }
    })
  );

  event.waitUntil(Promise.all(clickPromises));
});

/**
 * 6. Background Sync API Handler
 */
self.addEventListener('sync', (event) => {
  if (event.tag === 'sync-family-posts' || event.tag === 'sync-offline-queue') {
    console.log('[SW] Background sync triggered:', event.tag);
    event.waitUntil(
      self.clients.matchAll().then((clients) => {
        clients.forEach((client) => {
          client.postMessage({ type: 'DRAIN_OFFLINE_QUEUE' });
        });
      })
    );
  }
});

/**
 * 7. Message Listener (Skip Waiting & Security Logout Purge)
 */
self.addEventListener('message', (event) => {
  if (event.data?.action === 'skipWaiting') {
    self.skipWaiting();
  }

  // Marcus's SecOps Logout Cache Purge: remove all dynamic HTML & user-scoped image caches
  if (event.data?.action === 'clearUserCache') {
    console.log('[SW] Purging dynamic and private image user caches upon logout');
    event.waitUntil(
      caches.keys().then((keys) =>
        Promise.all(
          keys
            .filter((k) => k === DYNAMIC_CACHE || k === IMAGE_CACHE || k.startsWith('fp-dynamic-') || k.startsWith('fp-images-'))
            .map((k) => caches.delete(k))
        )
      )
    );
  }
});