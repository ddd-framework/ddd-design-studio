'use strict';
const test = require('node:test');
const assert = require('node:assert');
const { insertThemeIntoHtml, applyThemeInPage, prepareHtml, THEME_STYLE_SELECTOR, THEME_POSITION_SELECTOR } = require('../renderer');

const THEME = '<style data-design-theme>:root{--p:red}</style>';

test('without a marker the theme goes first in <head>, as before contract 2', () => {
  assert.strictEqual(insertThemeIntoHtml('<html><head><title>t</title></head></html>', THEME), `<html><head>${THEME}<title>t</title></head></html>`);
  assert.strictEqual(insertThemeIntoHtml('<p>no head</p>', THEME), `${THEME}<p>no head</p>`);
  assert.strictEqual(insertThemeIntoHtml('<head></head>', ''), '<head></head>');
});

test('with the marker the theme goes right after it', () => {
  const html = '<html><head><link rel="stylesheet" href="r.css"><meta data-design-theme-position><style>.a{}</style></head></html>';
  assert.strictEqual(
    insertThemeIntoHtml(html, THEME),
    `<html><head><link rel="stylesheet" href="r.css"><meta data-design-theme-position>${THEME}<style>.a{}</style></head></html>`
  );
  assert.strictEqual(insertThemeIntoHtml('<head><meta data-design-theme-position=""/></head>', THEME), `<head><meta data-design-theme-position=""/>${THEME}</head>`);
  // a marker that is not a void element: after its end tag
  assert.strictEqual(insertThemeIntoHtml('<head><template data-design-theme-position></template></head>', THEME), `<head><template data-design-theme-position></template>${THEME}</head>`);
  // an attribute that only starts with the marker's name is no marker
  assert.strictEqual(insertThemeIntoHtml('<head><meta data-design-theme-position-x></head>', THEME), `<head>${THEME}<meta data-design-theme-position-x></head>`);
});

/** A fake document for the in-page function: records where the style went. */
const fakeDocument = hasMarker => {
  const calls = [];
  const oldTheme = { remove: () => calls.push('remove old theme') };
  return {
    calls,
    querySelectorAll: selector => (selector === THEME_STYLE_SELECTOR ? [oldTheme] : []),
    querySelector: selector =>
      selector === THEME_POSITION_SELECTOR && hasMarker ? { insertAdjacentHTML: (where, html) => calls.push(`marker ${where} ${html}`) } : null,
    head: { insertAdjacentHTML: (where, html) => calls.push(`head ${where} ${html}`) },
  };
};

test('in the page: the old theme is removed, the new one goes after the marker or first in <head>', () => {
  const original = globalThis.document;
  try {
    globalThis.document = fakeDocument(false);
    applyThemeInPage([THEME_STYLE_SELECTOR, THEME_POSITION_SELECTOR, THEME]);
    assert.deepStrictEqual(globalThis.document.calls, ['remove old theme', `head afterbegin ${THEME}`]);
    globalThis.document = fakeDocument(true);
    applyThemeInPage([THEME_STYLE_SELECTOR, THEME_POSITION_SELECTOR, THEME]);
    assert.deepStrictEqual(globalThis.document.calls, ['remove old theme', `marker afterend ${THEME}`]);
    globalThis.document = fakeDocument(true);
    applyThemeInPage([THEME_STYLE_SELECTOR, THEME_POSITION_SELECTOR, '']);
    assert.deepStrictEqual(globalThis.document.calls, ['remove old theme']);
  } finally {
    globalThis.document = original;
  }
});

test('prepareHtml is unchanged: scripts removed unless kept, fonts first in <head>', () => {
  const prepared = prepareHtml('<html><head></head><body><script>x()</script><p>a</p><script src="y.js"/></body></html>');
  assert.match(prepared, /^<html><head><style data-design-renderer-fonts>@font-face/);
  assert.doesNotMatch(prepared, /<script/);
  assert.match(prepareHtml('<head></head><script>x()</script>', true), /<script>x\(\)<\/script>$/);
});
