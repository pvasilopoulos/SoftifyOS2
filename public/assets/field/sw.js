/* Service worker της εφαρμογής επισκέψεων: η σελίδα και τα αρχεία της από την cache όταν δεν υπάρχει δίκτυο */
'use strict';
var BASE = '__BASE__';
var CACHE = 'fx-__VERSION__';
var SHELL = BASE + '/field';

self.addEventListener('install', function (e) {
    e.waitUntil(caches.open(CACHE).then(function (c) {
        return fetch(SHELL, { credentials: 'same-origin' }).then(function (r) { if (r.ok && !r.redirected) return c.put(SHELL, r); }).catch(function () {});
    }).then(function () { return self.skipWaiting(); }));
});

self.addEventListener('activate', function (e) {
    e.waitUntil(caches.keys().then(function (keys) {
        return Promise.all(keys.filter(function (k) { return k.indexOf('fx-') === 0 && k !== CACHE; }).map(function (k) { return caches.delete(k); }));
    }).then(function () { return self.clients.claim(); }));
});

self.addEventListener('fetch', function (e) {
    var req = e.request;
    if (req.method !== 'GET') return;
    var url = new URL(req.url);
    if (url.origin !== location.origin) return;
    var path = url.pathname;

    // Η σελίδα: δίκτυο πρώτα, αλλιώς η αποθηκευμένη
    if (req.mode === 'navigate' && path === SHELL) {
        e.respondWith(fetch(req).then(function (r) {
            if (r.ok && !r.redirected) { var copy = r.clone(); caches.open(CACHE).then(function (c) { c.put(SHELL, copy); }); }
            return r;
        }).catch(function () { return caches.match(SHELL); }));
        return;
    }
    // Αρχεία εμφάνισης (css/js/εικονίδιο) και φωτογραφίες: cache, με ανανέωση στο παρασκήνιο
    if (path.indexOf(BASE + '/assets/') === 0 || path.indexOf(BASE + '/field/photo/') === 0) {
        e.respondWith(caches.open(CACHE).then(function (c) {
            return c.match(req).then(function (hit) {
                var net = fetch(req).then(function (r) { if (r.ok) c.put(req, r.clone()); return r; }).catch(function () { return hit; });
                return hit || net;
            });
        }));
    }
    // Τα δεδομένα (/field/data) τα κρατά η ίδια η εφαρμογή στη συσκευή (IndexedDB)
});
