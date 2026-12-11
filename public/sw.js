// Service Worker für zwei Zwecke:
//
// 1. Web-Push-Benachrichtigungen (siehe src/Infrastructure/Push/
//    WebPushSender.php und resources/views/profile/display.php) —
//    unverändert gegenüber der ursprünglichen, minimalen Fassung.
//
// 2. PWA-Installierbarkeit + Offline-Verfügbarkeit der ECHT statischen
//    Dateien (CSS, JS, Icons, Manifest). Bewusst NICHT gecacht werden:
//    - alle serverseitig gerenderten Seiten (sie enthalten pro Aufruf ein
//      frisches CSRF-Token und immer aktuelle Daten aus der Datenbank —
//      ein gecachtes HTML-Dokument würde mit einem veralteten Token
//      ausgeliefert und dadurch jede zustandsändernde Aktion mit 403
//      scheitern lassen),
//    - alle API-/Datenabrufe,
//    - alle Bilder (Artikel-/Beleg-Anhänge usw.; Ausnahme: Firmenlogo,
//      Hintergrund und Favicon mit Versionsparameter, siehe BRANDING_CACHE)
//      — sie kommen aus der Datenbank bzw. dem Upload-Verzeichnis
//      und sollen laut Vorgabe immer frisch nachgeladen werden, nicht aus
//      dem Cache.
//
// Registriert wird dieser Service Worker global in resources/views/
// layout.php (und den eigenständigen auth/*-Seiten, die layout.php nicht
// einbinden) als echte Datei unter /sw.js (siehe public/.htaccess —
// existierende Dateien werden NICHT an den PHP-Front-Controller
// weitergereicht), damit der Registrierungs-Scope die gesamte Anwendung
// abdeckt.

// Bei Änderungen an einer der unten gelisteten statischen Dateien (z. B.
// nach "npm run build:css") diese Versionsnummer erhöhen — das legt beim
// nächsten Seitenaufruf einen neuen Cache an und räumt in activate() den
// alten auf, statt auf die (im Hintergrund laufende, also nicht sofort
// sichtbare) Stale-while-revalidate-Aktualisierung zu warten.
var CACHE_VERSION = 'static-v5';

// Firmenlogo/Hintergrund/Favicon mit Versionsparameter (?v=…, ändert sich bei
// jedem Upload, siehe CompanyBranding::versioned()). Eigener Cache, der beim
// Versions-Bump oben NICHT geleert wird.
var BRANDING_CACHE = 'branding-v1';
var BRANDING_PATHS = ['/firmenlogo', '/firmenlogo-dark', '/firmenhintergrund', '/firmenhintergrund-anmeldung', '/firmen-favicon', '/app-icon/192', '/app-icon/512', '/app-icon/maskable', '/app-icon/apple'];

// Ersatzseite, wenn eine Seite nicht geladen werden kann (siehe fetch-Handler).
var OFFLINE_URL = '/offline.html';

var PRECACHE_URLS = [
  OFFLINE_URL,
  '/assets/js/load-errors.js',
  '/assets/css/app.css',
  '/assets/js/barcode-scanner.js',
  '/assets/js/inventory-scan.js',
  '/manifest.webmanifest',
  '/favicon.ico',
  '/assets/img/icons/favicon-16.png',
  '/assets/img/icons/favicon-32.png',
  '/assets/img/icons/icon-192.png',
  '/assets/img/icons/icon-512.png',
  '/assets/img/icons/icon-maskable-512.png',
  '/assets/img/icons/apple-touch-icon.png',
];

self.addEventListener('install', function (event) {
  event.waitUntil(
    caches.open(CACHE_VERSION).then(function (cache) {
      return cache.addAll(PRECACHE_URLS);
    })
  );
  // Sofort aktiv werden, statt auf das Schließen aller offenen Tabs zu
  // warten — bei einer intern genutzten Verwaltungssoftware ist das
  // unproblematisch und sorgt dafür, dass ein Versions-Bump zügig greift.
  self.skipWaiting();
});

self.addEventListener('activate', function (event) {
  event.waitUntil(
    caches.keys().then(function (keys) {
      return Promise.all(
        keys
          .filter(function (key) { return key !== CACHE_VERSION && key !== BRANDING_CACHE; })
          .map(function (key) { return caches.delete(key); })
      );
    }).then(function () {
      return self.clients.claim();
    })
  );
});

function isPrecachedAsset(url) {
  if (url.origin !== self.location.origin) {
    return false;
  }
  return PRECACHE_URLS.indexOf(url.pathname) !== -1;
}

self.addEventListener('fetch', function (event) {
  if (event.request.method !== 'GET') {
    return; // POST/PUT/DELETE unverändert direkt ans Netzwerk (Formulare, API-Schreibzugriffe).
  }

  var url = new URL(event.request.url);

  // Videos (Hintergrundvideo) werden in Teilen (Range) geladen — die gehen
  // direkt ans Netzwerk, ein gecachter Komplett-Abruf würde Safari stören.
  if (event.request.headers.has('range') || event.request.destination === 'video') {
    return;
  }

  // Schriftdateien der Oberfläche (/schriften/{id}/{schnitt}?v=…) wie das Branding behandeln.
  var isUiFont = url.origin === self.location.origin && url.pathname.indexOf('/schriften/') === 0 && url.searchParams.has('v');
  if (isUiFont || (url.origin === self.location.origin && BRANDING_PATHS.indexOf(url.pathname) !== -1 && url.searchParams.has('v'))) {
    // Cache-first: die URL ändert sich bei jedem neuen Upload, eine
    // gecachte Antwort ist also nie veraltet. Ältere Versionen derselben
    // Datei werden beim Speichern der neuen entfernt.
    event.respondWith(
      caches.open(BRANDING_CACHE).then(function (cache) {
        return cache.match(event.request).then(function (cached) {
          if (cached) {
            return cached;
          }
          return fetch(event.request).then(function (response) {
            if (response && response.ok) {
              var copy = response.clone();
              cache.keys().then(function (requests) {
                requests.forEach(function (request) {
                  if (new URL(request.url).pathname === url.pathname) {
                    cache.delete(request);
                  }
                });
                cache.put(event.request, copy);
              });
            }
            return response;
          });
        });
      })
    );
    return;
  }

  // Seitenaufrufe: immer frisch vom Netzwerk (nichts gecacht, siehe oben).
  // Schlägt der Abruf fehl (keine Verbindung, Server nicht erreichbar),
  // statt einer leeren Seite die Ersatzseite mit "Erneut versuchen" zeigen —
  // in der installierten App gibt es keine Browser-Fehlerseite.
  if (event.request.mode === 'navigate' && url.origin === self.location.origin) {
    event.respondWith(
      fetch(event.request).catch(function () {
        return caches.match(OFFLINE_URL).then(function (cached) {
          return cached || new Response(
            '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Keine Verbindung</title>' +
            '<p style="font-family:sans-serif;padding:2rem;text-align:center">Die Seite konnte nicht geladen werden. <a href="">Erneut versuchen</a></p>',
            { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } }
          );
        });
      })
    );
    return;
  }

  if (!isPrecachedAsset(url)) {
    // Alles andere (Seiten, API, Bilder/Uploads) bewusst NICHT abgefangen —
    // der Browser behandelt die Anfrage genauso, als gäbe es diesen Service
    // Worker nicht, und lädt immer frisch vom Server.
    return;
  }

  // Stale-while-revalidate: aus dem Cache sofort antworten (schnell, auch
  // offline verfügbar), im Hintergrund parallel eine frische Version holen
  // und den Cache für den nächsten Aufruf aktualisieren.
  event.respondWith(
    caches.open(CACHE_VERSION).then(function (cache) {
      return cache.match(event.request).then(function (cached) {
        var networkFetch = fetch(event.request).then(function (response) {
          if (response && response.ok) {
            cache.put(event.request, response.clone());
          }
          return response;
        }).catch(function () {
          return cached; // offline und nicht im Cache: nichts weiter zu tun, cached ist ggf. bereits undefined
        });

        return cached || networkFetch;
      });
    })
  );
});

self.addEventListener('push', function (event) {
  var data = { title: 'Materialverleih', body: '', url: '/' };

  if (event.data) {
    try {
      var parsed = event.data.json();
      data.title = parsed.title || data.title;
      data.body = parsed.body || data.body;
      data.url = parsed.url || data.url;
    } catch (e) {
      // Falls die Nutzlast unerwartet kein JSON ist, wird der reine Text
      // als Nachrichtentext verwendet, statt die Benachrichtigung ganz
      // ausfallen zu lassen.
      data.body = event.data.text();
    }
  }

  event.waitUntil(
    self.registration.showNotification(data.title, {
      body: data.body,
      icon: '/assets/img/icons/icon-192.png',
      badge: '/assets/img/icons/icon-192.png',
      data: { url: data.url },
    })
  );
});

self.addEventListener('notificationclick', function (event) {
  event.notification.close();

  var targetUrl = (event.notification.data && event.notification.data.url) || '/';

  event.waitUntil(
    clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (windowClients) {
      for (var i = 0; i < windowClients.length; i++) {
        var client = windowClients[i];
        if ('focus' in client) {
          client.navigate(targetUrl);
          return client.focus();
        }
      }
      if (clients.openWindow) {
        return clients.openWindow(targetUrl);
      }
    })
  );
});
