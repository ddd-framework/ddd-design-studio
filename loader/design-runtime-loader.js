/*
 * Design Studio runtime loader (runtime contract 1). The studio inlines this file VERBATIM at the end of a board's
 * body, directly followed by the runtime's classic scripts, and allows it in the board's policy by the SHA-256 of
 * this exact file content: any change to this file changes that hash.
 *
 * 1. at once: in-memory stand-ins for localStorage, sessionStorage and document.cookie (empty, never reported);
 * 2. after DOMContentLoaded (the runtime's scripts have run by then): one DesignStudioRuntime.mount() per mount point
 *    (div[data-design-component]); mount points that slot content brings into the document are mounted in further
 *    rounds (at most MAXIMUM_ROUNDS);
 * 3. a failed mount point is replaced by a marked box with the reason; the others go on;
 * 4. when every mount settled or the board's time limit passed: data-design-failed-mounts and
 *    data-design-board-ready ("ready" or "failed") on the html element (the thumbnail renderer waits for it).
 *    The loader removes both attributes before anything else: only its own mark counts. A renderer that set
 *    window.__designStudioReadyNonce before the page loaded gets it back as data-design-ready-nonce with the mark
 *    (the loader takes the value and deletes the global before any runtime script runs);
 * 5. with the mark, in a frame only: one message to the embedding page, { type: "design-studio-board-ready",
 *    state: "ready" | "failed" } (target "*": it carries nothing but the state); the studio's canvas keeps the
 *    board's thumbnail until it arrives. Nothing else of the parent frame is read or written.
 *
 * Plain ES2018, no dependency, no network. Required from node (tests) it only exports its
 * functions; it runs only in a document as a script.
 */
(function () {
  'use strict';

  var RUNTIME_CONTRACT = 1;
  var DEFAULT_READY_TIMEOUT_MILLISECONDS = 10000;
  var MAXIMUM_ROUNDS = 8;
  var MAXIMUM_MESSAGE_LENGTH = 300;
  var MOUNT_POINT_SELECTOR = 'div[data-design-component]';
  var HANDLED_ATTRIBUTE = 'data-design-mounted';
  var READY_ATTRIBUTE = 'data-design-board-ready';
  var FAILED_MOUNTS_ATTRIBUTE = 'data-design-failed-mounts';
  var NONCE_ATTRIBUTE = 'data-design-ready-nonce';
  var NONCE_GLOBAL_NAME = '__designStudioReadyNonce';
  var READY_MESSAGE_TYPE = 'design-studio-board-ready';
  var PROBLEM_STYLE = 'display:inline-block;box-sizing:border-box;max-width:100%;margin:2px;padding:4px 8px;'
    + 'border:2px dashed #c62828;border-radius:4px;background:#fff4f4;color:#b71c1c;'
    + 'font:12px/1.4 system-ui,-apple-system,sans-serif;white-space:normal;text-align:left';

  /** The board's time limit in milliseconds from data-design-ready-timeout; the default when absent or invalid. */
  function readReadyTimeout(script) {
    var value = script && script.dataset ? Number(script.dataset.designReadyTimeout) : NaN;
    return isFinite(value) && value > 0 ? value : DEFAULT_READY_TIMEOUT_MILLISECONDS;
  }

  /** A Storage-like object in memory: values are strings, keys keep their insertion order. */
  function createMemoryStorage() {
    var entries = new Map();
    var storage = {
      getItem: function (key) {
        key = String(key);
        return entries.has(key) ? entries.get(key) : null;
      },
      setItem: function (key, value) {
        entries.set(String(key), String(value));
      },
      removeItem: function (key) {
        entries.delete(String(key));
      },
      clear: function () {
        entries.clear();
      },
      key: function (index) {
        var keys = Array.from(entries.keys());
        index = Math.floor(Number(index));
        return index >= 0 && index < keys.length ? keys[index] : null;
      }
    };
    Object.defineProperty(storage, 'length', { enumerable: true, get: function () { return entries.size; } });
    return storage;
  }

  /**
   * A cookie jar in memory: write() takes what a page assigns to document.cookie ("name=value; path=/; ..."), keeps
   * name and value and ignores the attributes, except that an expiry in the past or max-age <= 0 removes the cookie;
   * read() gives "a=b; c=d".
   */
  function createCookieJar() {
    var cookies = new Map();
    function read() {
      var parts = [];
      cookies.forEach(function (value, name) {
        parts.push(name === '' ? value : name + '=' + value);
      });
      return parts.join('; ');
    }
    function write(text) {
      var segments = String(text).split(';');
      var pair = segments[0];
      var separator = pair.indexOf('=');
      var name = separator < 0 ? '' : pair.slice(0, separator).trim();
      var value = separator < 0 ? pair.trim() : pair.slice(separator + 1).trim();
      var maxAge = null;
      var expires = null;
      for (var index = 1; index < segments.length; index++) {
        var attribute = segments[index];
        var attributeSeparator = attribute.indexOf('=');
        var attributeName = (attributeSeparator < 0 ? attribute : attribute.slice(0, attributeSeparator)).trim().toLowerCase();
        var attributeValue = attributeSeparator < 0 ? '' : attribute.slice(attributeSeparator + 1).trim();
        if (attributeName === 'max-age' && /^-?\d+$/.test(attributeValue)) maxAge = Number(attributeValue);
        if (attributeName === 'expires' && !isNaN(Date.parse(attributeValue))) expires = Date.parse(attributeValue);
      }
      if (name === '' && value === '') return;
      // max-age wins over expires, as in a browser
      var isExpired = maxAge !== null ? maxAge <= 0 : (expires !== null && expires <= Date.now());
      if (isExpired) cookies.delete(name);
      else cookies.set(name, value);
    }
    return { read: read, write: write };
  }

  /** Installs the stand-ins on the window and the document; the real storage is never touched. */
  function installStandIns(win, doc) {
    var localStorage = createMemoryStorage();
    var sessionStorage = createMemoryStorage();
    var cookieJar = createCookieJar();
    try {
      Object.defineProperty(win, 'localStorage', { configurable: true, enumerable: true, get: function () { return localStorage; } });
      Object.defineProperty(win, 'sessionStorage', { configurable: true, enumerable: true, get: function () { return sessionStorage; } });
      Object.defineProperty(doc, 'cookie', {
        configurable: true,
        enumerable: true,
        get: function () { return cookieJar.read(); },
        set: function (text) { cookieJar.write(text); }
      });
    } catch (error) {
      // a property that cannot be replaced stays as it is
    }
  }

  /** Why the global object cannot mount anything, or null when it can. */
  function describeRuntimeProblem(runtime) {
    if (!runtime || (typeof runtime !== 'object' && typeof runtime !== 'function')) return 'no DesignStudioRuntime';
    if (runtime.contract !== RUNTIME_CONTRACT) return 'runtime contract ' + String(runtime.contract) + ', expected ' + RUNTIME_CONTRACT;
    if (typeof runtime.mount !== 'function') return 'DesignStudioRuntime.mount is missing';
    return null;
  }

  function isSlotTemplate(node) {
    return node.localName === 'template' && node.hasAttribute('data-design-slot');
  }

  /**
   * The mount request of a mount point (runtime contract 1). Slot templates (direct children) become fragments and
   * are removed from the element. Throws an Error when data-design-props is not a JSON object (never evaluated).
   */
  function buildMountRequest(element, doc) {
    var props = null;
    if (element.hasAttribute('data-design-props')) {
      var parsed;
      try {
        parsed = JSON.parse(element.getAttribute('data-design-props'));
      } catch (error) {
        parsed = undefined;
      }
      if (parsed === null || typeof parsed !== 'object' || Array.isArray(parsed)) throw new Error('props are not a JSON object');
      props = parsed;
    }
    var slots = {};
    var templates = Array.prototype.filter.call(element.children, isSlotTemplate);
    for (var index = 0; index < templates.length; index++) {
      var slotName = templates[index].getAttribute('data-design-slot') || 'default';
      if (!Object.prototype.hasOwnProperty.call(slots, slotName)) slots[slotName] = doc.importNode(templates[index].content, true);
      element.removeChild(templates[index]);
    }
    return {
      name: element.getAttribute('data-design-component'),
      variant: element.hasAttribute('data-design-variant') ? element.getAttribute('data-design-variant') : null,
      example: element.hasAttribute('data-design-example') ? element.getAttribute('data-design-example') : null,
      props: props,
      slots: slots
    };
  }

  /** Starts one mount: a promise that rejects for a bad request, a synchronous throw or a non-thenable return. */
  function startMount(runtime, element, doc) {
    try {
      var result = runtime.mount(element, buildMountRequest(element, doc));
      if (!result || typeof result.then !== 'function') return Promise.reject(new Error('mount() did not return a promise'));
      return Promise.resolve(result);
    } catch (error) {
      return Promise.reject(error);
    }
  }

  function describeReason(reason) {
    var message = reason && typeof reason.message === 'string' ? reason.message : String(reason);
    return message.length > MAXIMUM_MESSAGE_LENGTH ? message.slice(0, MAXIMUM_MESSAGE_LENGTH) : message;
  }

  /** Replaces a failed mount point by the marked box; the message is text, never markup. */
  function replaceByProblemBox(doc, element, reason) {
    var box = doc.createElement('span');
    box.setAttribute('data-design-component-problem', 'mount-failed');
    box.setAttribute('style', PROBLEM_STYLE);
    box.textContent = 'Component "' + (element.getAttribute('data-design-component') || '') + '": ' + describeReason(reason);
    if (element.parentNode) element.replaceWith(box);
  }

  /** Mount points of the document that are not handled yet (template content is not part of the document). */
  function findMountPoints(doc) {
    return Array.prototype.filter.call(doc.querySelectorAll(MOUNT_POINT_SELECTOR), function (element) {
      return !element.hasAttribute(HANDLED_ATTRIBUTE);
    });
  }

  function formatSeconds(milliseconds) {
    return String(Math.round(milliseconds / 100) / 10);
  }

  /** Removes a mark the board brought along: only the loader's own mark counts. */
  function clearBoardMark(doc) {
    doc.documentElement.removeAttribute(READY_ATTRIBUTE);
    doc.documentElement.removeAttribute(FAILED_MOUNTS_ATTRIBUTE);
    doc.documentElement.removeAttribute(NONCE_ATTRIBUTE);
  }

  /** Takes the renderer's nonce from the window (and deletes it there); null when there is none. */
  function takeReadyNonce(win) {
    var nonce = null;
    try {
      var value = win[NONCE_GLOBAL_NAME];
      if (typeof value === 'string' && /^[A-Za-z0-9_-]{8,128}$/.test(value)) nonce = value;
      delete win[NONCE_GLOBAL_NAME];
    } catch (error) {
      // a global that cannot be read or deleted gives no nonce
    }
    return nonce;
  }

  function markBoard(doc, failedCount, nonce) {
    doc.documentElement.setAttribute(FAILED_MOUNTS_ATTRIBUTE, String(failedCount));
    if (nonce) doc.documentElement.setAttribute(NONCE_ATTRIBUTE, nonce);
    doc.documentElement.setAttribute(READY_ATTRIBUTE, failedCount > 0 ? 'failed' : 'ready');
  }

  /** In a frame: tells the embedding page the board's mark (READY_MESSAGE_TYPE); a top-level page posts nothing. */
  function reportBoardMark(win, failedCount) {
    try {
      if (win.parent && win.parent !== win) {
        win.parent.postMessage({ type: READY_MESSAGE_TYPE, state: failedCount > 0 ? 'failed' : 'ready' }, '*');
      }
    } catch (error) {
      // a parent that cannot be reached changes nothing on the board
    }
  }

  /**
   * Mounts every mount point of the board in rounds and marks the board. `readyTimeoutMilliseconds` is the board's
   * limit, `remainingMilliseconds` (default: the whole limit) what is left of it. Resolves with the number of failed
   * mount points.
   */
  function mountBoard(win, doc, readyTimeoutMilliseconds, remainingMilliseconds, nonce) {
    var board = { failedCount: 0, pending: [], isDone: false, timer: null, resolve: null };
    var runtimeProblem;
    try {
      runtimeProblem = describeRuntimeProblem(win.DesignStudioRuntime);
    } catch (error) {
      runtimeProblem = 'no DesignStudioRuntime';
    }
    var timeoutMessage = 'did not settle within ' + formatSeconds(readyTimeoutMilliseconds) + ' s';

    function fail(entry, reason) {
      if (entry.isSettled) return;
      entry.isSettled = true;
      board.failedCount++;
      replaceByProblemBox(doc, entry.element, reason);
    }
    function finish() {
      if (board.isDone) return;
      board.isDone = true;
      win.clearTimeout(board.timer);
      markBoard(doc, board.failedCount, nonce);
      reportBoardMark(win, board.failedCount);
      board.resolve(board.failedCount);
    }
    function onTimeout() {
      if (board.isDone) return;
      board.pending.forEach(function (entry) { fail(entry, new Error(timeoutMessage)); });
      finish();
    }
    function runRound(round) {
      if (board.isDone) return;
      var elements = findMountPoints(doc);
      var entries = elements.map(function (element) {
        element.setAttribute(HANDLED_ATTRIBUTE, '');
        return { element: element, isSettled: false };
      });
      if (entries.length === 0) return finish();
      if (runtimeProblem !== null || round > MAXIMUM_ROUNDS) {
        var reason = new Error(runtimeProblem !== null ? runtimeProblem : 'nested deeper than ' + MAXIMUM_ROUNDS + ' levels');
        entries.forEach(function (entry) { fail(entry, reason); });
        return finish();
      }
      board.pending = entries;
      var openCount = entries.length;
      entries.forEach(function (entry) {
        startMount(win.DesignStudioRuntime, entry.element, doc).then(
          function () {
            if (!entry.isSettled) entry.element.setAttribute(HANDLED_ATTRIBUTE, 'settled');
            entry.isSettled = true;
          },
          function (reason) { fail(entry, reason); }
        ).then(function () {
          openCount--;
          if (openCount === 0) runRound(round + 1);
        });
      });
    }

    return new Promise(function (resolve) {
      board.resolve = resolve;
      var remaining = remainingMilliseconds === undefined ? readyTimeoutMilliseconds : Math.max(0, remainingMilliseconds);
      board.timer = win.setTimeout(onTimeout, remaining);
      runRound(1);
    });
  }

  /** What runs in the board: stand-ins at once, the mounts after the runtime's scripts (DOMContentLoaded). */
  function start(win, doc, script) {
    var readyTimeoutMilliseconds = readReadyTimeout(script);
    var startedAt = Date.now();
    var nonce = takeReadyNonce(win);
    clearBoardMark(doc);
    installStandIns(win, doc);
    function mountAll() {
      clearBoardMark(doc);
      mountBoard(win, doc, readyTimeoutMilliseconds, readyTimeoutMilliseconds - (Date.now() - startedAt), nonce);
    }
    if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', mountAll, { once: true });
    else mountAll();
  }

  if (typeof module !== 'undefined' && module.exports) {
    module.exports = {
      readReadyTimeout: readReadyTimeout,
      createMemoryStorage: createMemoryStorage,
      createCookieJar: createCookieJar,
      installStandIns: installStandIns,
      describeRuntimeProblem: describeRuntimeProblem,
      buildMountRequest: buildMountRequest,
      mountBoard: mountBoard,
      clearBoardMark: clearBoardMark,
      takeReadyNonce: takeReadyNonce,
      start: start,
      PROBLEM_STYLE: PROBLEM_STYLE
    };
  }
  if (typeof document !== 'undefined' && document.currentScript) start(window, document, document.currentScript);
})();
