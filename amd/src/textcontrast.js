// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * The text contrast net: under a colour scheme, text that still fails contrast against what is behind it is made
 * lighter or darker until it passes (scope text-contrast-net.feature).
 *
 * A safety net, not the fix: every element it changes is a direct rule styles.css lacks. Each one carries
 * data-la-contrast (its own colour before), <html> carries data-a11y-contrast-fixed (how many), and with developer
 * debugging the console says which and why.
 *
 * Only the text colour moves: hue and chroma kept, OKLCH lightness moved by contrast.js towards() to the floor of
 * contrast.js textFloor(). Backgrounds, edges, underlines, weight and opacity stay, so every non-colour state mark
 * survives. Text over an image or gradient, hidden text, disabled controls, editable content, SVG text and the
 * plugin's own panel are never measured.
 *
 * @module     local_accessibility/textcontrast
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {dualWorst, textFloor, towards} from 'local_accessibility/contrast';

/** The plugin's own interface, which has its own colours. */
const OWN = '#local-accessibility-panel, .local-accessibility-launcher, .la-readbar, #la-icon-filters';
/** Disabled controls: WCAG exempts them, and their dimness is the disabled state mark. */
const DISABLED = ':disabled, [aria-disabled="true"], .disabled';
/** Form controls whose text is their value, not a text node. */
const CONTROLS = 'input:not([type="hidden"], [type="checkbox"], [type="radio"], [type="range"], [type="color"], ' +
    '[type="file"], [type="image"]), select';
/** Elements whose content is never page text. */
const NOT_TEXT = new Set(['SCRIPT', 'STYLE', 'NOSCRIPT', 'TEMPLATE', 'svg', 'IFRAME', 'OBJECT', 'CANVAS', 'VIDEO']);
/** Around a hovered or focused element, the part of the page whose text is measured again. */
const REGION = 'a, button, summary, label, [role], li, tr, td, th';
/** At most this many elements are measured again for one hover or focus. */
const REGION_CAP = 50;
/** Elements measured per batch; batches run until a task has spent this many milliseconds. */
const BATCH = 50;
const BUDGET_MS = 8;
/** Elements handed to the IntersectionObserver per task. */
const WATCH_PER_FRAME = 250;
/** Scheme tokens: a failing text in one of these colours means its surface was not repainted. */
const TOKENS = ['text', 'link', 'mark', 'ok-mark', 'warn-mark', 'bad-mark'];

/** @type {Map<HTMLElement, {value: string, priority: string, before: string}>} elements changed, and how to undo */
const changed = new Map();
/** @type {Set<Element>} elements waiting to be measured */
const queue = new Set();
/** @type {Set<Element>} elements this module wrote to in the current batch */
const touched = new Set();
let config = {enabled: false, debug: false};
let running = false;
let scheduled = false;
/** @type {IntersectionObserver|null} */
let io = null;
/** @type {MutationObserver|null} */
let mo = null;
/** @type {Set<Element>} elements whose subtree changed, collected until the next task */
const dirty = new Set();
/** @type {Set<Element>} elements waiting to be handed to the IntersectionObserver */
const watching = new Set();
let pumping = false;

/**
 * Run a function in a task of its own, after the current one. Not an animation frame: frame callbacks share a task
 * with the browser's own style and layout work, and the two together can block the page.
 *
 * @param {Function} fn
 */
const later = (fn) => {
    setTimeout(fn, 0);
};

/**
 * Parse a computed rgb()/rgba() colour.
 *
 * @param {string} c
 * @returns {number[]|null} [r, g, b, a]
 */
const parse = (c) => {
    const m = /^rgba?\(([^)]+)\)$/.exec(String(c).trim());
    if (!m) {
        return null;
    }
    const p = m[1].split(/[\s,/]+/).filter((v) => v !== '').map(Number);
    if (p.length < 3 || p.some((v) => Number.isNaN(v))) {
        return null;
    }
    return [p[0], p[1], p[2], p.length > 3 ? p[3] : 1];
};

/**
 * An [r, g, b] triple as #rrggbb.
 *
 * @param {number[]} c
 * @returns {string}
 */
const hex = (c) => '#' + c.slice(0, 3).map((v) => Math.round(Math.min(255, Math.max(0, v))).toString(16).padStart(2, '0'))
    .join('');

/**
 * #rrggbb as [r, g, b].
 *
 * @param {string} h
 * @returns {number[]}
 */
const rgb = (h) => [1, 3, 5].map((i) => parseInt(h.substr(i, 2), 16));

/**
 * A colour with alpha painted over an opaque one.
 *
 * @param {number[]} c [r, g, b, a]
 * @param {number[]} back [r, g, b]
 * @returns {number[]} [r, g, b]
 */
const over = (c, back) => [0, 1, 2].map((k) => c[k] * c[3] + back[k] * (1 - c[3]));

/**
 * Bootstrap 5 paints striped, hovered and coloured table cells with an inset box-shadow over the cell, not a
 * background colour: an inset shadow with a spread of at least half the element is a fill.
 *
 * @param {Element} e
 * @param {CSSStyleDeclaration} cs
 * @returns {number[][]} fills, bottom first
 */
const fills = (e, cs) => {
    if (cs.boxShadow === 'none' || !/inset/.test(cs.boxShadow)) {
        return [];
    }
    const r = e.getBoundingClientRect();
    const half = Math.min(r.width, r.height) / 2;
    const out = [];
    for (const part of String(cs.boxShadow).split(/,(?![^(]*\))/)) {
        if (!/inset/.test(part) || half <= 0) {
            continue;
        }
        const c = parse((/rgba?\([^)]*\)/.exec(part) || [''])[0]);
        const sizes = part.replace(/rgba?\([^)]*\)/, '').match(/-?[0-9.]+px/g) || [];
        const spread = sizes.length > 3 ? Math.abs(parseFloat(sizes[3])) : 0;
        if (c && c[3] > 0 && spread >= half) {
            out.push(c);
        }
    }
    return out.reverse();
};

/**
 * The opaque colour seen through an element, behind its children: its own fills and background colour over what is
 * seen through its parent, the canvas (white) at the top. Null when an image or gradient is in the way, since its
 * colour cannot be known from styles. DOM ancestry stands for stacking order (scope D14).
 *
 * @param {Element} e
 * @param {Map<Element, number[]|null>} cache for this batch
 * @returns {number[]|null}
 */
const backdrop = (e, cache) => {
    if (cache.has(e)) {
        return cache.get(e);
    }
    const cs = getComputedStyle(e);
    const bg = parse(cs.backgroundColor) || [0, 0, 0, 0];
    let out;
    if (cs.backgroundImage !== 'none') {
        out = null;
    } else {
        let base = [255, 255, 255];
        if (bg[3] < 1 && e.parentElement) {
            base = backdrop(e.parentElement, cache);
        }
        if (base !== null) {
            out = over(bg, base);
            for (const f of fills(e, cs)) {
                out = over(f, out);
            }
        }
    }
    cache.set(e, out ?? null);
    return out ?? null;
};

/**
 * The product of the opacities of an element and its ancestors.
 *
 * @param {Element} e
 * @param {Map<Element, number>} cache for this batch
 * @returns {number}
 */
const opacity = (e, cache) => {
    if (!e) {
        return 1;
    }
    if (!cache.has(e)) {
        cache.set(e, parseFloat(getComputedStyle(e).opacity) * opacity(e.parentElement, cache));
    }
    return cache.get(e);
};

/**
 * The scheme's token colours, as #rrggbb.
 *
 * @returns {Set<string>}
 */
const tokens = () => {
    const cs = getComputedStyle(document.documentElement);
    const out = new Set();
    TOKENS.forEach((t) => {
        const v = cs.getPropertyValue('--a11y-' + t).trim().toLowerCase();
        if (/^#[0-9a-f]{6}$/.test(v)) {
            out.add(v);
        }
    });
    return out;
};

/**
 * Whether the net must leave an element alone, before any style is read.
 *
 * @param {Element} el
 * @returns {boolean}
 */
const excluded = (el) => !el.isConnected || el.isContentEditable || !!el.closest(OWN) || !!el.closest(DISABLED) ||
    el.namespaceURI !== 'http://www.w3.org/1999/xhtml';

/**
 * Measure one element's own text and decide its colour.
 *
 * @param {HTMLElement} el
 * @param {Object} caches {back, opacity, tokens}
 * @returns {Object|null} {el, colour, before, reason}, or null when it passes or is skipped
 */
const measure = (el, caches) => {
    if (excluded(el)) {
        return null;
    }
    const cs = getComputedStyle(el);
    if (cs.display === 'none' || cs.visibility !== 'visible') {
        return null;
    }
    const rect = el.getBoundingClientRect();
    if (rect.width <= 1 || rect.height <= 1) {
        return null;
    }
    const fg = parse(cs.color);
    const op = opacity(el, caches.opacity);
    if (!fg || op <= 0) {
        return null;
    }
    const back = backdrop(el, caches.back);
    if (back === null) {
        log('skipped, image or gradient behind', el, cs.color);
        return null;
    }
    const backhex = hex(back);
    const floor = textFloor(parseFloat(cs.fontSize), parseInt(cs.fontWeight, 10) || 400);
    // What the eye sees: the colour, at its alpha times the opacity above it, over what is behind.
    const score = (c) => dualWorst(hex(over(c, back)), [backhex], floor.lc, floor.ratio);
    const seen = (h) => score([...rgb(h), op]);
    const now = score([fg[0], fg[1], fg[2], fg[3] * op]);
    if (now >= 1) {
        return null;
    }
    const start = hex(fg);
    let colour = towards(start, {page: backhex}, 1, (h) => seen(h));
    let reason = caches.tokens.has(start) ? 'surface' : 'text';
    if (colour === null) {
        const text = [...caches.tokens][0];
        const options = [text, '#000000', '#ffffff'].filter((c) => c);
        colour = options.reduce((best, c) => (seen(c) > seen(best) ? c : best));
        if (seen(colour) < 1) {
            reason = 'unreachable';
        }
    }
    // Never write a colour that reads worse than the page's own (scope R5).
    if (seen(colour) <= now) {
        return null;
    }
    return {el, colour, before: cs.color, reason};
};

/**
 * Log a decision when developer debugging is on.
 *
 * @param {string} what
 * @param {Element} el
 * @param {...string} rest
 */
const log = (what, el, ...rest) => {
    if (!config.debug) {
        return;
    }
    const path = [];
    for (let e = el; e && e !== document.body && path.length < 5; e = e.parentElement) {
        path.unshift(e.tagName.toLowerCase() + (e.id ? '#' + e.id : '') +
            (e.classList.length ? '.' + [...e.classList].slice(0, 3).join('.') : ''));
    }
    window.console.debug('local_accessibility text contrast: ' + what, path.join(' > '), ...rest);
};

/**
 * Take the net's colour off an element.
 *
 * @param {HTMLElement} el
 */
const undo = (el) => {
    const rec = changed.get(el);
    if (!rec) {
        return;
    }
    if (rec.value) {
        el.style.setProperty('color', rec.value, rec.priority);
    } else {
        el.style.removeProperty('color');
    }
    el.removeAttribute('data-la-contrast');
    changed.delete(el);
    touched.add(el);
};

/**
 * Put the net's colour on an element. Inline !important is the only thing that beats theme rules that are
 * !important themselves (scope D7).
 *
 * @param {Object} d a decision from measure()
 */
const write = (d) => {
    if (!changed.has(d.el)) {
        changed.set(d.el, {value: d.el.style.getPropertyValue('color'), priority: d.el.style.getPropertyPriority('color'),
            before: d.before});
    }
    d.el.style.setProperty('color', d.colour, 'important');
    d.el.setAttribute('data-la-contrast', changed.get(d.el).before);
    touched.add(d.el);
    log(d.reason, d.el, d.before, '->', d.colour);
};

/**
 * Forget the net's own style writes, so they cannot start another pass.
 */
const dropOwnRecords = () => {
    if (!mo) {
        return;
    }
    const rest = mo.takeRecords().filter((r) => !(r.type === 'attributes' && touched.has(r.target)));
    touched.clear();
    if (rest.length) {
        mutated(rest);
    }
};

/**
 * The elements under a root that hold their own text, and form controls.
 *
 * @param {Node} root
 * @returns {Set<HTMLElement>}
 */
const holders = (root) => {
    const out = new Set();
    if (root.nodeType === Node.TEXT_NODE) {
        if (root.parentElement && root.data.trim() !== '') {
            out.add(root.parentElement);
        }
        return out;
    }
    if (root.nodeType !== Node.ELEMENT_NODE || NOT_TEXT.has(root.nodeName) || root.closest(OWN)) {
        return out;
    }
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_ELEMENT + NodeFilter.SHOW_TEXT, {
        acceptNode: (n) => {
            if (n.nodeType === Node.ELEMENT_NODE) {
                return NOT_TEXT.has(n.nodeName) || n.matches(OWN) ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_SKIP;
            }
            return n.data.trim() !== '' ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_SKIP;
        },
    });
    for (let n = walker.nextNode(); n; n = walker.nextNode()) {
        out.add(n.parentElement);
    }
    if (root.matches(CONTROLS)) {
        out.add(root);
    }
    root.querySelectorAll(CONTROLS).forEach((c) => out.add(c));
    return out;
};

/**
 * Have an element measured when it comes within a screen of the viewport (again, if it was before). Elements are
 * handed to the IntersectionObserver a few hundred per task: the browser works out every observed element's
 * geometry in the frame it is first observed, and thousands at once (a long table) block the page.
 *
 * @param {Element} el
 */
const watch = (el) => {
    watching.add(el);
    if (!pumping) {
        pumping = true;
        later(pump);
    }
};

/**
 * Hand the next elements waiting in watch() to the IntersectionObserver.
 */
const pump = () => {
    pumping = false;
    if (!running) {
        watching.clear();
        return;
    }
    let n = 0;
    for (const el of watching) {
        if (n++ >= WATCH_PER_FRAME) {
            break;
        }
        watching.delete(el);
        io.unobserve(el);
        io.observe(el);
    }
    if (watching.size) {
        pumping = true;
        later(pump);
    }
};

/**
 * Measure queued elements in batches until the task's budget is spent; reads, then writes, per batch.
 */
const drain = () => {
    scheduled = false;
    if (!running) {
        return;
    }
    const t0 = performance.now();
    while (queue.size && performance.now() - t0 < BUDGET_MS) {
        const batch = [...queue].slice(0, BATCH);
        batch.forEach((el) => {
            queue.delete(el);
            undo(el);
        });
        const caches = {back: new Map(), opacity: new Map(), tokens: tokens()};
        const decisions = batch.map((el) => measure(el, caches)).filter((d) => d);
        decisions.forEach(write);
        dropOwnRecords();
    }
    if (queue.size) {
        schedule();
        return;
    }
    for (const el of changed.keys()) {
        if (!el.isConnected) {
            changed.delete(el);
        }
    }
    document.documentElement.setAttribute('data-a11y-contrast-fixed', String(changed.size));
};

/**
 * Run drain() in a task of its own.
 */
const schedule = () => {
    if (!scheduled) {
        scheduled = true;
        later(drain);
    }
};

/**
 * Queue elements for measuring now.
 *
 * @param {Iterable<Element>} els
 */
const enqueue = (els) => {
    for (const el of els) {
        queue.add(el);
    }
    schedule();
};

/**
 * Collect what changed on the page; it is looked at in the next task.
 *
 * @param {MutationRecord[]} records
 */
const mutated = (records) => {
    records.forEach((r) => {
        if (r.target === document.head) {
            // A style sheet added later can repaint any text: measure the page again once it applies.
            r.addedNodes.forEach((n) => {
                if (n.nodeName === 'STYLE') {
                    dirty.add(document.body);
                } else if (n.nodeName === 'LINK') {
                    n.addEventListener('load', () => mutated([{target: document.body, type: 'childList',
                        addedNodes: [document.body]}]), {once: true});
                }
            });
        } else if (r.type === 'attributes') {
            if (!touched.has(r.target)) {
                dirty.add(r.target);
            }
        } else {
            r.addedNodes.forEach((n) => dirty.add(n));
        }
    });
    if (dirty.size) {
        later(() => {
            const nodes = [...dirty];
            dirty.clear();
            const els = new Set();
            nodes.forEach((n) => holders(n).forEach((el) => els.add(el)));
            els.forEach(watch);
        });
    }
};

/**
 * The longest colour transition on an element, in milliseconds.
 *
 * @param {Element} el
 * @returns {number}
 */
const transitionMs = (el) => {
    const cs = getComputedStyle(el);
    const props = cs.transitionProperty.split(',').map((s) => s.trim());
    const durs = cs.transitionDuration.split(',').map((s) => parseFloat(s) * 1000);
    const delays = cs.transitionDelay.split(',').map((s) => parseFloat(s) * 1000);
    let max = 0;
    props.forEach((p, i) => {
        if (p === 'all' || p === 'color') {
            max = Math.max(max, (durs[i % durs.length] || 0) + (delays[i % delays.length] || 0));
        }
    });
    return max;
};

/**
 * Hover and focus: measure again the text a state rule may repaint, so the theme's own hover or focus colour shows
 * wherever it passes instead of being frozen by the net's inline colour (scope D8).
 *
 * @param {Event} e
 */
const stateChanged = (e) => {
    const t = e.target;
    if (!(t instanceof Element) || t.closest(OWN)) {
        return;
    }
    const els = new Set();
    for (const el of changed.keys()) {
        if (el.contains(t) || t.contains(el)) {
            els.add(el);
        }
    }
    const region = t.closest(REGION) || t;
    [...holders(region)].slice(0, REGION_CAP).forEach((el) => els.add(el));
    if (!els.size) {
        return;
    }
    enqueue(els);
    const wait = transitionMs(region);
    if (wait > 0) {
        setTimeout(() => running && enqueue(els), wait + 50);
    }
};

/**
 * Start the net on this page, if a colour scheme is on and the user has not chosen exact low-contrast colours.
 */
const start = () => {
    const html = document.documentElement;
    if (running || !config.enabled || !document.body || !html.hasAttribute('data-a11y-colour') ||
            html.hasAttribute('data-a11y-lowcontrast')) {
        return;
    }
    running = true;
    io = new IntersectionObserver((entries) => {
        const els = entries.filter((en) => en.isIntersecting).map((en) => en.target);
        els.forEach((el) => io.unobserve(el));
        if (els.length) {
            enqueue(els);
        }
    }, {rootMargin: '100% 0px'});
    mo = new MutationObserver(mutated);
    mo.observe(document.body, {childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'style']});
    mo.observe(document.head, {childList: true});
    holders(document.body).forEach(watch);
    ['mouseover', 'mouseout', 'focusin', 'focusout'].forEach((type) => document.addEventListener(type, stateChanged, true));
};

/**
 * Stop the net and take every colour it wrote off the page.
 */
const stop = () => {
    if (!running) {
        return;
    }
    running = false;
    io.disconnect();
    mo.disconnect();
    io = null;
    mo = null;
    queue.clear();
    dirty.clear();
    watching.clear();
    [...changed.keys()].forEach(undo);
    touched.clear();
    ['mouseover', 'mouseout', 'focusin', 'focusout'].forEach((type) => document.removeEventListener(type, stateChanged, true));
    document.documentElement.removeAttribute('data-a11y-contrast-fixed');
};

/**
 * Initialise.
 *
 * @param {Object} options {enabled: the site setting, debug: developer debugging}
 */
export const init = (options) => {
    config = {enabled: !!options?.enabled, debug: !!options?.debug};
    start();
    document.addEventListener('local_accessibility:changed', (e) => {
        if (e.detail.feature === 'colour') {
            stop();
            start();
        }
    });
};
