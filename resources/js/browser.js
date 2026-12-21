/*
 * laracheck browser SDK: JavaScript errors, page views, network breadcrumbs and session replays,
 * sent to your own Laravel app (POST {path}/ingest). Added to your pages by the laracheck package.
 *
 * Linking with the server: every same-origin fetch/XHR carries X-Laracheck-Session and page loads carry
 * the laracheck_sid cookie, so requests and PHP exceptions are stored with the session id; the server
 * answers with X-Laracheck-Trace, which ends up in the breadcrumbs of JavaScript errors.
 */
import { onCLS, onFCP, onINP, onLCP, onTTFB } from 'web-vitals';

(function () {
  'use strict';

  if (window.Laracheck && window.Laracheck.__sdk) return;
  var script = document.currentScript || document.querySelector('script[data-laracheck-sdk]');
  if (!script || !script.dataset.endpoint) return;

  var d = script.dataset;
  var cfg = {
    endpoint: d.endpoint,
    recorder: d.recorder,
    trace: d.trace || null,
    replaySessions: parseFloat(d.replaySessions || '0') || 0,
    replayErrors: parseFloat(d.replayErrors || '0') || 0,
    replayCheckout: parseInt(d.replayCheckout || '0', 10) || 0,
    maskInputs: d.maskInputs !== '0',
    maskText: d.maskText === '1',
    release: d.release || null,
    websockets: d.websockets !== '0',
  };

  var KEY = 'laracheck:session';
  var IDLE_MS = 30 * 60 * 1000;
  var FLUSH_MS = 4000;
  var MAX_CRUMBS = 50;
  var MAX_ERRORS_PER_PAGE = 30;
  var origin = location.origin;
  var nativeFetch = window.fetch ? window.fetch.bind(window) : null;
  var ingestPath = new URL(cfg.endpoint, location.href).pathname;

  // ---- session: one per tab (sessionStorage), new after 30 minutes without activity --------------

  function uuid() {
    if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
    var b = new Uint8Array(16);
    (window.crypto || window.msCrypto).getRandomValues(b);
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    var h = Array.prototype.map.call(b, function (x) { return (x + 0x100).toString(16).slice(1); }).join('');
    return h.slice(0, 8) + '-' + h.slice(8, 12) + '-' + h.slice(12, 16) + '-' + h.slice(16, 20) + '-' + h.slice(20);
  }

  function load() {
    try {
      var s = JSON.parse(sessionStorage.getItem(KEY) || 'null');
      if (s && s.id && Date.now() - s.last < IDLE_MS) return s;
    } catch (e) { /* storage blocked */ }
    return null;
  }

  // replay mode: "session" = record everything, "buffer" = keep the last minute in memory and send it
  // only when an error happens, "off" = no recording
  function pickMode() {
    if (Math.random() < cfg.replaySessions) return 'session';
    if (Math.random() < cfg.replayErrors) return 'buffer';
    return 'off';
  }

  var session = load() || { id: uuid(), mode: pickMode(), entry: location.href, last: Date.now() };

  // ---- Core Web Vitals: final values arrive when the page is hidden; registered before our own
  // "hidden" handlers so they are known by the time the last payload is sent -----------------------

  var vitals = {};
  var vitalsSent = false;
  try {
    [onLCP, onINP, onCLS, onFCP, onTTFB].forEach(function (on) {
      on(function (metric) { vitals[metric.name.toLowerCase()] = metric.value; });
    });
  } catch (e) { /* unsupported browser */ }

  function queueVitals() {
    if (vitalsSent || !Object.keys(vitals).length) return;
    vitalsSent = true;
    queue.push(Object.assign({ type: 'vitals', url: location.href, trace_id: cfg.trace, timestamp: Date.now() }, vitals));
  }

  function save() {
    session.last = Date.now();
    try { sessionStorage.setItem(KEY, JSON.stringify(session)); } catch (e) { /* ignore */ }
    // the active tab owns the cookie, so plain page loads and form posts are linked to it
    document.cookie = 'laracheck_sid=' + session.id + '; path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
  }
  save();
  document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') save(); });
  window.addEventListener('focus', save);

  // ---- transport ---------------------------------------------------------------------------------

  var queue = [];
  var replayQueue = [];
  var replaySeq = 0;
  var timer = null;

  function enqueue(event, soon) {
    queue.push(event);
    schedule(soon ? 50 : FLUSH_MS);
  }

  function schedule(ms) {
    if (timer && ms >= FLUSH_MS) return;
    clearTimeout(timer);
    timer = setTimeout(function () { flush(false); }, ms);
  }

  function payload() {
    socketStats();
    var events = queue.splice(0);
    if (replayQueue.length) events.push({ type: 'replay', seq: replaySeq++, events: replayQueue.splice(0) });
    if (!events.length) return null;
    return JSON.stringify({
      session: { id: session.id, url: session.entry, screen: screen.width + 'x' + screen.height, replay: session.mode },
      sent_at: Date.now(),
      events: events,
    });
  }

  function flush(unloading) {
    clearTimeout(timer);
    timer = null;
    var body = payload();
    if (!body) return;
    save();

    if (unloading) {
      // the page is going away: no time to compress, hand it to the browser
      var blob = new Blob([body], { type: 'text/plain' });
      if (!(navigator.sendBeacon && navigator.sendBeacon(cfg.endpoint, blob)) && nativeFetch) {
        nativeFetch(cfg.endpoint, { method: 'POST', body: blob, keepalive: true, credentials: 'omit' }).catch(function () {});
      }
      return;
    }

    if (!nativeFetch) return;
    if (window.CompressionStream && body.length > 2048) {
      new Response(new Blob([body]).stream().pipeThrough(new CompressionStream('gzip'))).blob().then(function (gz) {
        return post(cfg.endpoint + (cfg.endpoint.indexOf('?') < 0 ? '?' : '&') + 'z=1', gz);
      }).catch(function () { post(cfg.endpoint, body); });
    } else {
      post(cfg.endpoint, body);
    }
  }

  function post(url, body) {
    var size = body.size || body.length || 0;
    return nativeFetch(url, {
      method: 'POST', body: body, credentials: 'omit', keepalive: size < 60000, headers: { 'Content-Type': 'text/plain' },
    }).then(function (res) {
      // the server keeps at most browser.replay.max_session_mb of recording per session
      if (res.headers.get('X-Laracheck-Replay') === 'stop') stopRecording();
    }).catch(function () {});
  }

  window.addEventListener('pagehide', function () { queueVitals(); flush(true); });
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'hidden') { queueVitals(); flush(false); }
  });

  // ---- breadcrumbs -------------------------------------------------------------------------------

  var crumbs = [];

  function crumb(type, message, data) {
    crumbs.push({ type: type, message: String(message).slice(0, 500), data: data || undefined, timestamp: Date.now() });
    if (crumbs.length > MAX_CRUMBS) crumbs.shift();
  }

  function isOurs(url) {
    try { return new URL(url, location.href).pathname === ingestPath; } catch (e) { return false; }
  }

  function sameOrigin(url) {
    try { return new URL(url, location.href).origin === origin; } catch (e) { return false; }
  }

  function short(url) {
    try {
      var u = new URL(url, location.href);
      return u.origin === origin ? u.pathname + u.search : u.href;
    } catch (e) { return String(url); }
  }

  function describe(el) {
    if (!el || !el.tagName) return '';
    var s = el.tagName.toLowerCase();
    if (el.id) s += '#' + el.id;
    if (typeof el.className === 'string' && el.className.trim()) s += '.' + el.className.trim().split(/\s+/).slice(0, 2).join('.');
    var label = el.getAttribute('aria-label') || (el.tagName !== 'INPUT' && el.tagName !== 'TEXTAREA' ? (el.textContent || '') : '');
    label = label.replace(/\s+/g, ' ').trim().slice(0, 60);
    return label ? s + ' "' + label + '"' : s;
  }

  document.addEventListener('click', function (e) {
    var el = e.target && e.target.closest ? e.target.closest('a,button,input,select,textarea,label,[role=button],[onclick]') || e.target : e.target;
    if (el && el.closest && el.closest('[data-laracheck-block],[data-laracheck-mask]')) return;
    crumb('click', describe(el));
  }, true);

  if (nativeFetch) {
    window.fetch = function (input, init) {
      var url = typeof input === 'string' ? input : (input && (input.href || input.url)) || '';
      var method = ((init && init.method) || (input && input.method) || 'GET').toUpperCase();
      if (isOurs(url)) return nativeFetch(input, init);
      if (sameOrigin(url)) {
        try {
          init = Object.assign({}, init);
          var headers = new Headers(init.headers || (input instanceof Request ? input.headers : undefined));
          headers.set('X-Laracheck-Session', session.id);
          init.headers = headers;
        } catch (e) { /* leave the request alone */ }
      }
      var start = performance.now();
      return nativeFetch(input, init).then(function (res) {
        crumb('fetch', method + ' ' + short(url), {
          status: res.status, duration: Math.round(performance.now() - start), trace_id: res.headers.get('X-Laracheck-Trace') || undefined,
        });
        return res;
      }, function (err) {
        crumb('fetch', method + ' ' + short(url), { error: String(err && err.message || err) });
        throw err;
      });
    };
  }

  if (window.XMLHttpRequest) {
    var open = XMLHttpRequest.prototype.open;
    var send = XMLHttpRequest.prototype.send;
    XMLHttpRequest.prototype.open = function (method, url) {
      this.__laracheck = { method: String(method || 'GET').toUpperCase(), url: String(url) };
      return open.apply(this, arguments);
    };
    XMLHttpRequest.prototype.send = function () {
      var info = this.__laracheck;
      if (info && !isOurs(info.url)) {
        if (sameOrigin(info.url)) {
          try { this.setRequestHeader('X-Laracheck-Session', session.id); } catch (e) { /* not opened */ }
        }
        var xhr = this;
        var start = performance.now();
        xhr.addEventListener('loadend', function () {
          var trace;
          try { trace = xhr.getResponseHeader('X-Laracheck-Trace') || undefined; } catch (e) { trace = undefined; }
          crumb('xhr', info.method + ' ' + short(info.url), { status: xhr.status, duration: Math.round(performance.now() - start), trace_id: trace });
        });
      }
      return send.apply(this, arguments);
    };
  }

  ['error', 'warn'].forEach(function (level) {
    var original = console[level];
    if (!original) return;
    console[level] = function () {
      try {
        crumb('console', Array.prototype.map.call(arguments, function (a) {
          return a instanceof Error ? a.message : typeof a === 'object' ? safeJson(a) : String(a);
        }).join(' '), { level: level });
      } catch (e) { /* ignore */ }
      return original.apply(this, arguments);
    };
  });

  function safeJson(v) {
    try { return JSON.stringify(v).slice(0, 300); } catch (e) { return String(v); }
  }

  // ---- WebSockets (Laravel Echo with Reverb, Pusher, Ably... or any other): connections, close codes,
  // message counts and sizes. Never the content of a message; URLs without their query string, which
  // may carry an app key -----------------------------------------------------------------------------

  var sockets = [];

  function socketUrl(url) {
    try { var u = new URL(String(url), location.href); return u.protocol + '//' + u.host + u.pathname; } catch (e) { return ''; }
  }

  function dataSize(data) {
    if (typeof data === 'string') return data.length;
    if (data && typeof data.byteLength === 'number') return data.byteLength;
    if (data && typeof data.size === 'number') return data.size;
    return 0;
  }

  function socketEvent(s) {
    s.dirty = false;
    return {
      type: 'websocket', id: s.id, url: s.url, timestamp: s.created, opened_at: s.opened || undefined, closed_at: s.closed || undefined,
      code: s.code, clean: s.clean, failed: s.failed, messages_in: s.inn, messages_out: s.out, bytes_in: s.bytesIn, bytes_out: s.bytesOut,
    };
  }

  // open connections: their counters ride along with the next payload
  function socketStats() {
    sockets.forEach(function (s) { if (s.dirty) queue.push(socketEvent(s)); });
    sockets = sockets.filter(function (s) { return !s.closed; });
  }

  function trackSocket(ws, url) {
    var s = { id: uuid(), url: socketUrl(url), created: Date.now(), opened: 0, closed: 0, code: undefined, clean: undefined,
      failed: false, inn: 0, out: 0, bytesIn: 0, bytesOut: 0, dirty: true };
    if (!s.url) return;
    var host = s.url.replace(/^wss?:\/\//, '').split('/')[0];
    sockets.push(s);

    ws.addEventListener('open', function () {
      s.opened = Date.now(); s.dirty = true;
      crumb('websocket', 'connected ' + host);
      schedule(FLUSH_MS);
    });
    ws.addEventListener('message', function (e) {
      s.inn++; s.bytesIn += dataSize(e.data);
      if (!s.dirty) { s.dirty = true; schedule(60000); }
    });
    ws.addEventListener('error', function () {
      s.failed = true; s.dirty = true;
      crumb('websocket', 'error ' + host);
    });
    ws.addEventListener('close', function (e) {
      s.closed = Date.now(); s.code = e.code; s.clean = !!e.wasClean; s.dirty = true;
      if (!s.opened) s.failed = true;
      crumb('websocket', 'closed ' + host + ' (' + e.code + ')');
      schedule(e.code === 1000 || e.code === 1001 ? FLUSH_MS : 50);
    });

    var send = ws.send;
    ws.send = function (data) {
      var result = send.apply(ws, arguments); // throws while still connecting: then nothing was sent
      s.out++; s.bytesOut += dataSize(data);
      if (!s.dirty) { s.dirty = true; schedule(60000); }
      return result;
    };
  }

  if (cfg.websockets && window.WebSocket) {
    var NativeWebSocket = window.WebSocket;
    var TrackedWebSocket = function WebSocket(url, protocols) {
      var ws = protocols === undefined ? new NativeWebSocket(url) : new NativeWebSocket(url, protocols);
      try { trackSocket(ws, url); } catch (e) { /* never let monitoring break the page */ }
      return ws;
    };
    TrackedWebSocket.prototype = NativeWebSocket.prototype;
    ['CONNECTING', 'OPEN', 'CLOSING', 'CLOSED'].forEach(function (k) { TrackedWebSocket[k] = NativeWebSocket[k]; });
    window.WebSocket = TrackedWebSocket;
  }

  // ---- page views (SPA navigations included) -----------------------------------------------------

  var lastUrl = null;

  function pageView(trace) {
    if (location.href === lastUrl) return;
    if (lastUrl) crumb('navigation', short(lastUrl) + ' → ' + short(location.href));
    lastUrl = location.href;
    enqueue({ type: 'pageview', url: location.href, title: document.title, trace_id: trace || null, timestamp: Date.now() }, !trace);
  }

  ['pushState', 'replaceState'].forEach(function (name) {
    var original = history[name];
    history[name] = function () {
      var result = original.apply(this, arguments);
      setTimeout(function () { pageView(null); }, 0);
      return result;
    };
  });
  window.addEventListener('popstate', function () { pageView(null); });

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { pageView(cfg.trace); });
  } else {
    pageView(cfg.trace);
  }

  // ---- errors ------------------------------------------------------------------------------------

  var sentErrors = 0;
  var recent = {};

  function parseStack(stack) {
    var frames = [];
    String(stack || '').split('\n').forEach(function (line) {
      var m = line.match(/^\s*at (?:(.+?) \()?(.+?):(\d+):(\d+)\)?\s*$/) || line.match(/^\s*(.*?)@(.+?):(\d+):(\d+)\s*$/);
      if (m && frames.length < 50) {
        frames.push({ function: m[1] || undefined, file: m[2], line: +m[3], column: +m[4] });
      }
    });
    return frames;
  }

  function capture(error, options) {
    try {
      options = options || {};
      var isError = error instanceof Error || (error && typeof error === 'object' && 'message' in error && 'stack' in error);
      var name = isError ? (error.name || 'Error') : 'Error';
      var message = isError ? String(error.message) : typeof error === 'string' ? error : safeJson(error);
      var stack = isError && error.stack ? String(error.stack) : '';
      var frames = parseStack(stack);
      if (!frames.length && options.filename) {
        frames = [{ file: options.filename, line: options.lineno || undefined, column: options.colno || undefined }];
      }

      var key = name + message + (frames[0] ? frames[0].file + frames[0].line : '');
      if (recent[key] && Date.now() - recent[key] < 2000) return;
      recent[key] = Date.now();
      if (++sentErrors > MAX_ERRORS_PER_PAGE) return;

      enqueue({
        type: 'error',
        name: name,
        message: message.slice(0, 4000),
        stack: stack.slice(0, 20000),
        frames: frames,
        url: location.href,
        timestamp: Date.now(),
        handled: !!options.handled,
        mechanism: options.mechanism || 'manual',
        breadcrumbs: crumbs.slice(),
        trace_id: cfg.trace,
        release: cfg.release,
        context: Object.assign({}, context, options.context || {}),
      }, true);

      keepReplayForError();
    } catch (e) { /* never let monitoring break the page */ }
  }

  var context = {};

  window.addEventListener('error', function (e) {
    if (!e || (!e.error && !e.message)) return; // resource load errors etc.
    capture(e.error || e.message, { mechanism: 'onerror', filename: e.filename, lineno: e.lineno, colno: e.colno });
  });

  window.addEventListener('unhandledrejection', function (e) {
    var reason = e && e.reason;
    if (reason instanceof Error) {
      capture(reason, { mechanism: 'unhandledrejection' });
    } else {
      capture({ name: 'UnhandledRejection', message: typeof reason === 'string' ? reason : safeJson(reason), stack: '' }, { mechanism: 'unhandledrejection' });
    }
  });

  // ---- session replay (rrweb, loaded only for sessions that record) -------------------------------

  var recording = false;
  var stopRrweb = null;
  var buffers = [[]]; // buffer mode: events since the last two checkouts (30–60 s)

  function stopRecording() {
    if (session.mode === 'off') return;
    session.mode = 'off'; // also for the next pages of this session
    save();
    if (stopRrweb) { try { stopRrweb(); } catch (e) { /* already stopped */ } }
    stopRrweb = null;
    replayQueue = [];
    buffers = [[]];
  }

  function keepReplayForError() {
    if (session.mode !== 'buffer') return;
    session.mode = 'session'; // from now on this session is recorded like a sampled one
    save();
    if (recording) {
      replayQueue = buffers.reduce(function (all, part) { return all.concat(part); }, []).concat(replayQueue);
      buffers = [[]];
    }
  }

  function startRecording() {
    var rrweb = window.__laracheckRrweb;
    if (!rrweb || recording) return;
    recording = true;
    stopRrweb = rrweb.record({
      emit: function (event, isCheckout) {
        if (session.mode === 'off') return;
        if (session.mode === 'session') {
          replayQueue.push(event);
          if (event.type === 2) schedule(300); // full snapshot: send it early, it is what playback needs
          else if (replayQueue.length > 2000) schedule(50);
          else schedule(FLUSH_MS);
        } else {
          if (isCheckout) {
            buffers.push([]);
            if (buffers.length > 2) buffers.shift();
          }
          buffers[buffers.length - 1].push(event);
        }
      },
      checkoutEveryNms: session.mode === 'buffer' ? 30000 : (cfg.replayCheckout || 5 * 60000),
      maskAllInputs: cfg.maskInputs,
      maskTextSelector: cfg.maskText ? '*' : '[data-laracheck-mask]',
      blockSelector: '[data-laracheck-block]',
      sampling: { mousemove: 50, scroll: 150, media: 800, input: 'last' },
      slimDOMOptions: { script: true, comment: true, headFavicon: true, headWhitespace: true, headMetaSocial: true, headMetaRobots: true, headMetaVerification: true },
      recordCanvas: false,
      collectFonts: false,
    });
  }

  function loadRecorder() {
    if (session.mode === 'off' || !cfg.recorder) return;
    var s = document.createElement('script');
    s.src = cfg.recorder;
    s.async = true;
    if (script.nonce) s.nonce = script.nonce;
    s.onload = startRecording;
    (document.head || document.documentElement).appendChild(s);
  }

  if (document.readyState === 'complete') loadRecorder();
  else window.addEventListener('load', loadRecorder);

  // ---- public API --------------------------------------------------------------------------------

  window.Laracheck = {
    __sdk: true,
    sessionId: session.id,
    captureException: function (error, ctx) { capture(error, { mechanism: 'manual', handled: true, context: ctx }); },
    captureMessage: function (message, ctx) { capture({ name: 'Message', message: String(message), stack: '' }, { mechanism: 'manual', handled: true, context: ctx }); },
    addBreadcrumb: function (type, message, data) { crumb(type || 'custom', message, data); },
    setContext: function (values) { Object.assign(context, values || {}); },
    flush: function () { flush(false); },
  };
})();
