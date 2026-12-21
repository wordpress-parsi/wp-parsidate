'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const pluginRoot = path.resolve(__dirname, '../..');

/**
 * Creates a lightweight DOM/WP-data harness to execute built checkout city bundles.
 *
 * @param {object} options Test harness options.
 * @return {object} Harness state and helpers.
 */
function createHarness(options = {}) {
  const readyState = options.readyState || 'complete';
  const listeners = {};
  const elementsById = new Map();
  let selectedCityUpdate = null;

  function makeElement(tagName, attrs = {}) {
    const children = [];
    const classes = new Set((attrs.className || '').split(/\s+/).filter(Boolean));
    const elListeners = {};
    const node = {
      tagName: tagName.toUpperCase(),
      id: attrs.id || '',
      name: '',
      value: attrs.value || '',
      textContent: attrs.textContent || '',
      disabled: false,
      style: {
        display: '',
        removeProperty(prop) {
          if (prop === 'display') {
            this.display = '';
          }
        },
      },
      attributes: {},
      parentNode: null,
      parentElement: null,
      children,
      classList: {
        add(...tokens) {
          tokens.forEach((tok) => classes.add(tok));
        },
        remove(...tokens) {
          tokens.forEach((tok) => classes.delete(tok));
        },
        contains(tok) {
          return classes.has(tok);
        },
      },
      get className() {
        return Array.from(classes).join(' ');
      },
      set className(val) {
        classes.clear();
        String(val || '').split(/\s+/).filter(Boolean).forEach((tok) => classes.add(tok));
      },
      set innerHTML(html) {
        children.length = 0;
        if (html && html.includes('<select')) {
          const container = makeElement('div', { className: 'wc-blocks-components-select' });
          const label = makeElement('label', { className: 'wc-blocks-components-select__label' });
          const select = makeElement('select', { className: 'wc-blocks-components-select__select' });
          container.appendChild(label);
          container.appendChild(select);
          node.appendChild(container);
        }
      },
      get options() {
        return children;
      },
      get firstChild() {
        return children[0] || null;
      },
      appendChild(child) {
        child.parentNode = node;
        child.parentElement = node;
        children.push(child);
        if (child.id) {
          elementsById.set(child.id, child);
        }
        return child;
      },
      insertBefore(newNode, refNode) {
        newNode.parentNode = node;
        newNode.parentElement = node;
        const idx = children.indexOf(refNode);
        if (idx === -1) {
          children.push(newNode);
        } else {
          children.splice(idx, 0, newNode);
        }
        const walk = (n) => {
          if (n.id) {
            elementsById.set(n.id, n);
          }
          n.children.forEach(walk);
        };
        walk(newNode);
        return newNode;
      },
      remove() {
        if (node.parentNode) {
          const idx = node.parentNode.children.indexOf(node);
          if (idx !== -1) {
            node.parentNode.children.splice(idx, 1);
          }
        }
        if (node.id) {
          elementsById.delete(node.id);
        }
      },
      setAttribute(name, val) {
        node.attributes[name] = String(val);
      },
      getAttribute(name) {
        return Object.prototype.hasOwnProperty.call(node.attributes, name) ? node.attributes[name] : null;
      },
      removeAttribute(name) {
        delete node.attributes[name];
      },
      addEventListener(type, fn) {
        elListeners[type] = elListeners[type] || [];
        elListeners[type].push(fn);
      },
      dispatchChange(val) {
        node.value = val;
        (elListeners.change || []).forEach((fn) => fn());
      },
      closest(selector) {
        const wanted = selector.replace(/^\./, '');
        let cur = node;
        while (cur) {
          if (cur.classList.contains(wanted)) {
            return cur;
          }
          cur = cur.parentNode;
        }
        return null;
      },
      querySelector(selector) {
        const isClass = selector.startsWith('.');
        const target = isClass ? selector.slice(1) : selector.toUpperCase();
        for (const child of children) {
          if (isClass ? child.classList.contains(target) : child.tagName === target) {
            return child;
          }
          const nested = child.querySelector(selector);
          if (nested) {
            return nested;
          }
        }
        return null;
      },
      querySelectorAll(selector) {
        const matches = [];
        const isClass = selector.startsWith('.');
        const target = isClass ? selector.slice(1) : selector.toUpperCase();
        for (const child of children) {
          if (isClass ? child.classList.contains(target) : child.tagName === target) {
            matches.push(child);
          }
          matches.push(...child.querySelectorAll(selector));
        }
        return matches;
      },
    };
    if (node.id) {
      elementsById.set(node.id, node);
    }
    return node;
  }

  const form = makeElement('div');
  const cityWrap = makeElement('div', {
    className: 'wc-block-components-text-input wc-block-components-address-form__city',
  });
  const cityLabel = makeElement('label', { textContent: 'شهر' });
  const cityInput = makeElement('input', { id: 'billing-city' });
  cityWrap.appendChild(cityLabel);
  cityWrap.appendChild(cityInput);
  form.appendChild(cityWrap);

  const windowObj = {
    WpPdWcBlockCityData: options.cityData === undefined
      ? {
          cities: {
            RKH: ['مشهد', 'گلبهار', 'نیشابور'],
          },
          i18n: {
            select: 'شهر را انتخاب کنید',
            first: 'ابتدا استان را انتخاب کنید',
          },
        }
      : options.cityData,
    wp: {
      data: {
        subscribe() {},
        select(storeName) {
          if (storeName === 'wc/store/cart') {
            return {
              getCustomerData() {
                return {
                  billingAddress: {
                    country: 'IR',
                    state: 'RKH',
                    city: '',
                  },
                };
              },
            };
          }
          return {
            getValidationError() {
              return null;
            },
          };
        },
        dispatch(storeName) {
          if (storeName === 'wc/store/cart') {
            return {
              setBillingAddress(patch) {
                selectedCityUpdate = patch;
              },
            };
          }
          return {
            clearValidationError() {},
          };
        },
      },
    },
    setTimeout(fn) {
      fn();
      return 1;
    },
    setInterval() {
      return 1;
    },
  };

  const documentObj = {
    readyState,
    body: form,
    addEventListener(type, fn) {
      listeners[type] = listeners[type] || [];
      listeners[type].push(fn);
    },
    createElement(tag) {
      return makeElement(tag);
    },
    getElementById(id) {
      return elementsById.get(id) || null;
    },
  };

  return {
    context: {
      window: windowObj,
      document: documentObj,
      console,
    },
    fireDomReady() {
      (listeners.DOMContentLoaded || []).forEach((fn) => fn());
    },
    getElementById(id) {
      return elementsById.get(id) || null;
    },
    cityWrap,
    getSelectedCityUpdate() {
      return selectedCityUpdate;
    },
  };
}

const bundleRelPaths = [
  'assets/js/woocommerce-checkout-block-city.min.js',
  'assets/js/woocommerce-checkout-block-city.js',
];

/**
 * Executes a built checkout city bundle in a fresh harness.
 *
 * @param {string} bundleRelPath Bundle path relative to the plugin root.
 * @param {object} options Harness options.
 * @return {object} Harness state and helpers.
 */
function runBundle(bundleRelPath, options) {
  const code = fs.readFileSync(path.join(pluginRoot, bundleRelPath), 'utf8');
  const harness = createHarness(options);

  vm.runInNewContext(code, harness.context);

  return harness;
}

for (const bundleRelPath of bundleRelPaths) {
  test(`${bundleRelPath} executes without ReferenceError and builds Iran city select`, () => {
    const harness = runBundle(bundleRelPath, { readyState: 'complete' });

    const holder = harness.getElementById('wpp-billing-city-holder');
    const select = harness.getElementById('wpp-billing-city');

    assert.ok(holder, 'Expected billing city holder to be inserted');
    assert.ok(select, 'Expected billing city <select> to be created');
    assert.equal(harness.cityWrap.style.display, 'none');
    assert.deepEqual(
      select.options.map((opt) => opt.value),
      ['', 'مشهد', 'گلبهار', 'نیشابور']
    );

    select.dispatchChange('گلبهار');
    assert.equal(harness.getSelectedCityUpdate()?.city, 'گلبهار');
  });

  test(`${bundleRelPath} boots cleanly on DOMContentLoaded when readyState is loading`, () => {
    const harness = runBundle(bundleRelPath, { readyState: 'loading' });

    assert.equal(harness.getElementById('wpp-billing-city-holder'), null);

    harness.fireDomReady();
    const select = harness.getElementById('wpp-billing-city');
    assert.ok(select);
    assert.equal(select.disabled, false);
  });

  for (const [description, cityData] of [
    ['city data is null', null],
    ['city list is missing', {}],
  ]) {
    test(`${bundleRelPath} is a safe no-op when ${description}`, () => {
      const harness = runBundle(bundleRelPath, { readyState: 'complete', cityData });

      assert.equal(harness.getElementById('wpp-billing-city-holder'), null);
    });
  }
}
