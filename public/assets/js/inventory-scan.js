/*!
 * inventory-scan.js — scan page of an inventory count (migration 202,
 * resources/views/inventory-counts/scan.php).
 *
 * - Codes come from a hand scanner (keyboard input + Enter into the
 *   always-focused field) or the phone camera (BarcodeScanner in
 *   continuous mode, see barcode-scanner.js).
 * - Every scan is first written to a queue in IndexedDB and then sent to
 *   the server in batches. Without a connection the queue is kept and sent
 *   again as soon as the browser is online. Each scan carries a client id,
 *   so sending a batch twice does not count anything twice.
 * - If the count was closed in the meantime the server answers 409; the
 *   queue is kept and shown with a message (never dropped silently).
 * - The target list ticks off scanned units; the units scanned by other
 *   people are polled regularly.
 *
 * The page HTML itself is not cached by the service worker (CSRF token), so
 * the page must be opened while online; afterwards scanning works offline.
 */
(function (window, document) {
  'use strict';

  var config = window.INVENTORY_SCAN_CONFIG;
  if (!config) {
    return;
  }

  var DB_NAME = 'erm-inventory';
  var STORE = 'scan-queue';
  var SYNC_INTERVAL_MS = 20000;
  var POLL_INTERVAL_MS = 15000;

  var CATEGORY_LABELS = {
    gefunden: 'Gefunden',
    falscher_ort: 'Falscher Ort',
    ohne_lager: 'Ohne Soll-Lager',
    unstimmigkeit: 'Unstimmigkeit',
    wieder_aufgetaucht: 'Wieder aufgetaucht',
    unbekannt: 'Unbekannt'
  };
  var PROBLEM_CATEGORIES = ['falscher_ort', 'ohne_lager', 'unstimmigkeit', 'wieder_aufgetaucht', 'unbekannt'];

  var input = document.getElementById('inventory-scan-input');
  var form = document.getElementById('inventory-scan-form');
  var recentList = document.getElementById('inventory-recent');
  var statusEl = document.getElementById('inventory-sync-status');
  var errorEl = document.getElementById('inventory-sync-error');
  var discardBtn = document.getElementById('inventory-discard-queue');
  var foundCountEl = document.getElementById('inventory-found-count');
  var extraCountEl = document.getElementById('inventory-extra-count');
  var onlyMissing = document.getElementById('inventory-only-missing');
  var expectedRows = {};
  var numberToId = {};
  var scanned = config.scanned || {};
  var memoryQueue = [];
  var db = null;
  var syncing = false;
  var closed = false;

  Array.prototype.forEach.call(document.querySelectorAll('[data-unit-id]'), function (row) {
    expectedRows[row.getAttribute('data-unit-id')] = row;
    numberToId[row.getAttribute('data-number')] = row.getAttribute('data-unit-id');
  });

  // ---------------------------------------------------------------- queue

  function openDb() {
    return new Promise(function (resolve) {
      if (!window.indexedDB) {
        resolve(null);
        return;
      }
      var request;
      try {
        request = window.indexedDB.open(DB_NAME, 1);
      } catch (e) {
        resolve(null);
        return;
      }
      request.onupgradeneeded = function () {
        var store = request.result.createObjectStore(STORE, { keyPath: 'client_id' });
        store.createIndex('count_id', 'count_id', { unique: false });
      };
      request.onsuccess = function () { resolve(request.result); };
      request.onerror = function () { resolve(null); };
    });
  }

  function queuePut(entry) {
    if (!db) {
      memoryQueue.push(entry);
      return Promise.resolve();
    }
    return new Promise(function (resolve) {
      var tx = db.transaction(STORE, 'readwrite');
      tx.objectStore(STORE).put(entry);
      tx.oncomplete = function () { resolve(); };
      tx.onerror = function () { memoryQueue.push(entry); resolve(); };
    });
  }

  function queueAll() {
    if (!db) {
      return Promise.resolve(memoryQueue.slice());
    }
    return new Promise(function (resolve) {
      var tx = db.transaction(STORE, 'readonly');
      var request = tx.objectStore(STORE).index('count_id').getAll(config.countId);
      request.onsuccess = function () { resolve((request.result || []).concat(memoryQueue)); };
      request.onerror = function () { resolve(memoryQueue.slice()); };
    });
  }

  function queueDelete(clientIds) {
    memoryQueue = memoryQueue.filter(function (entry) { return clientIds.indexOf(entry.client_id) === -1; });
    if (!db || clientIds.length === 0) {
      return Promise.resolve();
    }
    return new Promise(function (resolve) {
      var tx = db.transaction(STORE, 'readwrite');
      var store = tx.objectStore(STORE);
      clientIds.forEach(function (id) { store.delete(id); });
      tx.oncomplete = function () { resolve(); };
      tx.onerror = function () { resolve(); };
    });
  }

  function uuid() {
    if (window.crypto && typeof window.crypto.randomUUID === 'function') {
      return window.crypto.randomUUID();
    }
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
      var r = Math.random() * 16 | 0;
      return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
    });
  }

  // ------------------------------------------------------------------- UI

  function setStatus(pending) {
    if (!statusEl) {
      return;
    }
    if (closed) {
      statusEl.textContent = pending + ' Scan(s) nicht übernommen';
    } else if (pending === 0) {
      statusEl.textContent = navigator.onLine ? 'Alles übertragen' : 'Offline – alles übertragen';
    } else {
      statusEl.textContent = (navigator.onLine ? 'Übertrage … ' : 'Offline – ') + pending + ' Scan(s) warten';
    }
    if (discardBtn) {
      discardBtn.classList.toggle('hidden', !(closed && pending > 0));
    }
  }

  function showError(message) {
    if (!errorEl) {
      return;
    }
    errorEl.textContent = message || '';
    errorEl.classList.toggle('hidden', !message);
  }

  function updateCounters() {
    var found = 0;
    var extra = 0;
    Object.keys(scanned).forEach(function (id) {
      if (expectedRows[id]) {
        found++;
      } else {
        extra++;
      }
    });
    if (foundCountEl) {
      foundCountEl.textContent = String(found);
    }
    if (extraCountEl) {
      extraCountEl.textContent = String(extra + (config.unknownCount || 0));
    }
  }

  function markRow(unitId, category, pending) {
    var row = expectedRows[unitId];
    if (!row) {
      return;
    }
    row.setAttribute('data-scanned', '1');
    var badge = row.querySelector('[data-role="state"]');
    if (badge) {
      badge.textContent = pending ? '⏳ erfasst' : '✓ ' + (CATEGORY_LABELS[category] || 'erfasst');
      badge.className = pending
        ? 'text-xs text-slate-500 dark:text-slate-400'
        : 'text-xs font-medium text-emerald-700 dark:text-emerald-400';
    }
    applyFilter();
  }

  function applyFilter() {
    var hide = onlyMissing && onlyMissing.checked;
    Object.keys(expectedRows).forEach(function (id) {
      var row = expectedRows[id];
      row.classList.toggle('hidden', !!hide && row.getAttribute('data-scanned') === '1');
    });
  }

  function addRecent(entry) {
    if (!recentList) {
      return null;
    }
    var li = document.createElement('li');
    li.className = 'flex items-start justify-between gap-3 px-3 py-2';
    li.setAttribute('data-client-id', entry.client_id);
    var left = document.createElement('div');
    var code = document.createElement('span');
    code.className = 'font-mono text-sm text-slate-800 dark:text-slate-200';
    code.textContent = entry.code;
    var msg = document.createElement('span');
    msg.className = 'block text-xs text-slate-500 dark:text-slate-400';
    msg.setAttribute('data-role', 'message');
    msg.textContent = navigator.onLine ? 'wird übertragen …' : 'offline gespeichert';
    left.appendChild(code);
    left.appendChild(msg);
    var time = document.createElement('span');
    time.className = 'shrink-0 text-xs text-slate-400 dark:text-slate-500';
    time.textContent = new Date(entry.scanned_at).toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    li.appendChild(left);
    li.appendChild(time);
    recentList.insertBefore(li, recentList.firstChild);
    while (recentList.children.length > 30) {
      recentList.removeChild(recentList.lastChild);
    }
    return li;
  }

  function applyResult(result) {
    var li = recentList ? recentList.querySelector('[data-client-id="' + result.client_id + '"]') : null;
    var problem = PROBLEM_CATEGORIES.indexOf(result.category) !== -1;
    if (li) {
      var msg = li.querySelector('[data-role="message"]');
      if (msg) {
        msg.textContent = (result.label ? result.label + ' – ' : '') + (result.duplicate ? 'bereits übertragen' : result.message);
        msg.className = 'block text-xs ' + (problem ? 'font-medium text-amber-700 dark:text-amber-400' : 'text-emerald-700 dark:text-emerald-400');
      }
    }
    if (result.inventory_number_id) {
      scanned[result.inventory_number_id] = result.category;
      markRow(result.inventory_number_id, result.category, false);
    } else if (!result.duplicate) {
      config.unknownCount = (config.unknownCount || 0) + 1;
    }
  }

  function feedback(problem) {
    if (navigator.vibrate) {
      navigator.vibrate(problem ? [80, 60, 80] : 40);
    }
  }

  // ----------------------------------------------------------------- sync

  function flush() {
    if (syncing || closed) {
      return queueAll().then(function (all) { setStatus(all.length); });
    }
    syncing = true;
    return queueAll().then(function (entries) {
      if (entries.length === 0 || !navigator.onLine) {
        setStatus(entries.length);
        syncing = false;
        return;
      }
      setStatus(entries.length);
      var body = new FormData();
      body.append('scans', JSON.stringify(entries.map(function (e) {
        return { code: e.code, client_id: e.client_id, scanned_at: e.scanned_at };
      })));
      return fetch(config.scanUrl, {
        method: 'POST',
        body: body,
        credentials: 'same-origin',
        headers: { 'X-CSRF-Token': window.CSRF_TOKEN || '', 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
      }).then(function (response) {
        var type = response.headers.get('Content-Type') || '';
        if (type.indexOf('application/json') === -1) {
          throw new Error('Keine gültige Antwort vom Server – bitte prüfen, ob du noch angemeldet bist.');
        }
        return response.json().then(function (data) {
          if (response.status === 409) {
            closed = true;
            showError(data.error || 'Die Inventur ist nicht mehr offen.');
            setStatus(entries.length);
            return;
          }
          if (!response.ok) {
            throw new Error(data.error || 'Übertragung fehlgeschlagen.');
          }
          showError('');
          (data.results || []).forEach(applyResult);
          updateCounters();
          return queueDelete(entries.map(function (e) { return e.client_id; })).then(function () {
            return queueAll().then(function (rest) { setStatus(rest.length); });
          });
        });
      }).catch(function (error) {
        showError(error && error.message ? error.message : 'Übertragung fehlgeschlagen – wird später erneut versucht.');
        setStatus(entries.length);
      }).then(function () {
        syncing = false;
      });
    });
  }

  function poll() {
    if (!navigator.onLine || document.hidden || closed) {
      return;
    }
    fetch(config.stateUrl, { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (response) { return response.ok ? response.json() : null; })
      .then(function (data) {
        if (!data) {
          return;
        }
        if (data.status !== 'offen') {
          closed = true;
          showError('Die Inventur wurde inzwischen ' + (data.status === 'abgeschlossen' ? 'abgeschlossen' : 'abgebrochen') + '.');
          queueAll().then(function (all) { setStatus(all.length); });
          return;
        }
        Object.keys(data.scanned || {}).forEach(function (id) {
          if (!scanned[id]) {
            scanned[id] = data.scanned[id];
            markRow(id, data.scanned[id], false);
          }
        });
        config.unknownCount = data.unknown_count || 0;
        updateCounters();
      })
      .catch(function () { /* offline: next poll */ });
  }

  // ---------------------------------------------------------------- input

  function handleCode(raw) {
    var code = String(raw || '').trim().toUpperCase();
    if (code === '' || closed) {
      return;
    }
    var entry = { client_id: uuid(), count_id: config.countId, code: code, scanned_at: new Date().toISOString() };
    addRecent(entry);
    var unitId = numberToId[code];
    if (unitId) {
      markRow(unitId, null, true);
    }
    feedback(!unitId);
    queuePut(entry).then(flush);
  }

  if (form && input) {
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      handleCode(input.value);
      input.value = '';
      input.focus();
    });
    // Keep the field focused for hand scanners, unless another control is used.
    document.addEventListener('click', function (event) {
      var target = event.target;
      if (target && target.closest && target.closest('input, select, textarea, button, a, dialog, label')) {
        return;
      }
      input.focus();
    });
  }

  if (onlyMissing) {
    onlyMissing.addEventListener('change', applyFilter);
  }

  if (discardBtn) {
    discardBtn.addEventListener('click', function () {
      queueAll().then(function (entries) {
        return queueDelete(entries.map(function (e) { return e.client_id; }));
      }).then(function () { setStatus(0); });
    });
  }

  if (window.BarcodeScanner && config.camera) {
    window.BarcodeScanner.attach({
      buttonId: config.camera.buttonId,
      dialogId: config.camera.dialogId,
      videoId: config.camera.videoId,
      flashId: config.camera.flashId,
      errorId: config.camera.errorId,
      cancelId: config.camera.cancelId,
      messages: config.camera.messages || {},
      onScan: handleCode
    });
  }

  window.addEventListener('online', function () { flush(); poll(); });
  window.addEventListener('offline', function () { queueAll().then(function (all) { setStatus(all.length); }); });
  document.addEventListener('visibilitychange', function () { if (!document.hidden) { flush(); poll(); } });

  Object.keys(scanned).forEach(function (id) { markRow(id, scanned[id], false); });
  updateCounters();

  openDb().then(function (database) {
    db = database;
    flush();
    window.setInterval(flush, SYNC_INTERVAL_MS);
    window.setInterval(poll, POLL_INTERVAL_MS);
  });
})(window, document);
