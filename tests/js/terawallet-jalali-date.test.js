'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const pluginRoot = path.resolve(__dirname, '../..');

class FakeElement {
  constructor(tag, attributes = {}) {
    this.tagName = tag.toUpperCase();
    this.nodeType = 1;
    this.attributes = {...attributes};
    this.listeners = {};
    this.children = [];
    this.parentNode = null;
    this.form = null;
    this.type = attributes.type || '';
    this.id = attributes.id || '';
    this.name = attributes.name || '';
    this.className = attributes.class || '';
    this.value = attributes.value || '';
  }

  get nextSibling() {
    if (!this.parentNode) {
      return null;
    }

    const index = this.parentNode.children.indexOf(this);

    return index === -1 ? null : this.parentNode.children[index + 1] || null;
  }

  getAttribute(name) {
    return Object.prototype.hasOwnProperty.call(this.attributes, name) ? this.attributes[name] : null;
  }

  setAttribute(name, value) {
    this.attributes[name] = String(value);
  }

  removeAttribute(name) {
    delete this.attributes[name];
  }

  hasAttribute(name) {
    return Object.prototype.hasOwnProperty.call(this.attributes, name);
  }

  addEventListener(type, handler) {
    (this.listeners[type] = this.listeners[type] || []).push(handler);
  }

  fire(type, event = {}) {
    (this.listeners[type] || []).forEach((handler) => handler(event));
  }

  insertBefore(node, reference) {
    if (node.parentNode) {
      const oldIndex = node.parentNode.children.indexOf(node);
      if (oldIndex !== -1) {
        node.parentNode.children.splice(oldIndex, 1);
      }
    }

    node.parentNode = this;
    const index = reference ? this.children.indexOf(reference) : -1;

    if (index === -1) {
      this.children.push(node);
    } else {
      this.children.splice(index, 0, node);
    }

    return node;
  }

  querySelectorAll() {
    return [];
  }
}

function createEnvironment(inputs, labels = []) {
  const document = {
    readyState: 'complete',
    body: new FakeElement('body'),
    listeners: {},
    createElement(tag) {
      return new FakeElement(tag);
    },
    querySelectorAll(selector) {
      if (selector === 'label[for]') {
        return labels;
      }

      return inputs.filter((input) => input.type === 'date');
    },
    addEventListener(type, handler) {
      (this.listeners[type] = this.listeners[type] || []).push(handler);
    }
  };

  inputs.forEach((input) => {
    if (!input.parentNode) {
      document.body.insertBefore(input, null);
    }
  });

  const engineSource = fs.readFileSync(path.join(pluginRoot, 'assets/js-admin/jalali-date.js'), 'utf8');
  const engineContext = {window: {}};
  vm.runInNewContext(engineSource, engineContext);

  const watchCalls = [];
  const window = {
    WpPdJalaliDate: engineContext.window.WpPdJalaliDate,
    jalaliDatepicker: {
      startWatch(options) {
        watchCalls.push(options);
      }
    },
    WpPdTeraWalletJalali: {
      context: 'front',
      months: ['Farvardin', 'Ordibehesht', 'Khordad', 'Tir', 'Mordad', 'Shahrivar', 'Mehr', 'Aban', 'Azar', 'Dey', 'Bahman', 'Esfand'],
      persianDigits: true,
      dateSeparator: '/'
    }
  };

  const context = {
    window,
    document,
    console,
    MutationObserver: class {
      observe() {}
    },
    setTimeout(callback) {
      callback();
      return 1;
    }
  };
  context.globalThis = context;
  vm.createContext(context);
  vm.runInContext(
    fs.readFileSync(path.join(pluginRoot, 'assets/js-src/terawallet-jalali-date.js'), 'utf8'),
    context
  );

  return {
    window,
    document,
    watchCalls,
    engine: engineContext.window.WpPdJalaliDate,
    instance: window.wppdTeraWalletJalali
  };
}

function expectedJalali(engine, gregorian) {
  const [gy, gm, gd] = gregorian.split('-').map(Number);
  const result = engine.toJalaali(gy, gm, gd);

  return result.jy + '/' + String(result.jm).padStart(2, '0') + '/' + String(result.jd).padStart(2, '0');
}

function expectedGregorian(engine, jalali) {
  const [jy, jm, jd] = jalali.split('/').map(Number);
  const result = engine.toGregorian(jy, jm, jd);

  return result.gy + '-' + String(result.gm).padStart(2, '0') + '-' + String(result.gd).padStart(2, '0');
}

test('replaces the statement date inputs with Jalali pickers and hidden Gregorian inputs', () => {
  const form = {
    listeners: {},
    addEventListener(type, handler) {
      (this.listeners[type] = this.listeners[type] || []).push(handler);
    }
  };
  const from = new FakeElement('input', {
    type: 'date',
    id: 'woo-wallet-statement-from',
    name: 'from',
    value: '2026-12-01',
    max: '2026-12-23',
    title: 'From date',
    required: ''
  });
  const to = new FakeElement('input', {
    type: 'date',
    id: 'woo-wallet-statement-to',
    name: 'to',
    value: '2026-12-23',
    max: '2026-12-23'
  });
  from.form = form;
  to.form = form;
  const fromLabel = new FakeElement('label', {for: 'woo-wallet-statement-from'});
  const toLabel = new FakeElement('label', {for: 'woo-wallet-statement-to'});

  const {engine, watchCalls} = createEnvironment([from, to], [fromLabel, toLabel]);

  assert.equal(from.type, 'hidden');
  assert.equal(from.value, '2026-12-01');
  assert.equal(from.name, 'from');
  assert.equal(from.hasAttribute('required'), false);
  assert.equal(from.hasAttribute('max'), false);

  const visibleFrom = from.parentNode.children[1];
  assert.equal(visibleFrom.type, 'text');
  assert.equal(visibleFrom.id, 'woo-wallet-statement-from-jalali');
  assert.equal(visibleFrom.value, expectedJalali(engine, '2026-12-01'));
  assert.equal(visibleFrom.getAttribute('data-jdp'), '');
  assert.equal(visibleFrom.getAttribute('data-jdp-only-date'), '');
  assert.equal(visibleFrom.getAttribute('data-jdp-target-value-input'), '#woo-wallet-statement-from');
  assert.equal(visibleFrom.getAttribute('data-jdp-target-value-type'), 'gregorian');
  assert.equal(visibleFrom.getAttribute('data-jdp-max-date'), expectedJalali(engine, '2026-12-23'));
  assert.equal(visibleFrom.getAttribute('title'), 'From date');
  assert.equal(visibleFrom.hasAttribute('required'), true);
  assert.equal(fromLabel.getAttribute('for'), 'woo-wallet-statement-from-jalali');
  assert.equal(toLabel.getAttribute('for'), 'woo-wallet-statement-to-jalali');

  assert.equal(watchCalls.length, 1);
  const options = watchCalls[0];
  assert.ok(options.selector.includes('input[data-jdp]'));
  assert.equal(options.separatorChars.date, '/');
  assert.equal(options.separatorChars.targetDate, '-');
  assert.equal(options.minDate, 'attr');
  assert.equal(options.maxDate, 'attr');
  assert.equal(options.targetValueInput, 'attr');
  assert.equal(options.targetValueType, 'attr');
  assert.equal(options.months.length, 12);
});

test('syncs the visible Jalali value back to the hidden Gregorian input', () => {
  const form = {
    listeners: {},
    addEventListener(type, handler) {
      (this.listeners[type] = this.listeners[type] || []).push(handler);
    },
    fire(type, event = {}) {
      (this.listeners[type] || []).forEach((handler) => handler(event));
    }
  };
  const input = new FakeElement('input', {
    type: 'date',
    id: 'woo-wallet-statement-from',
    name: 'from',
    value: '2026-12-01'
  });
  input.form = form;

  const {engine} = createEnvironment([input]);
  const visible = input.parentNode.children[1];

  visible.value = '1405/09/12';
  visible.fire('change');
  assert.equal(input.value, expectedGregorian(engine, '1405/09/12'));

  visible.value = '۱۴۰۵/۰۹/۱۲';
  visible.fire('keyup');
  assert.equal(input.value, expectedGregorian(engine, '1405/09/12'));

  // An invalid Jalali date must not overwrite the last valid Gregorian value.
  const previous = input.value;
  visible.value = '1405/13/01';
  visible.fire('change');
  assert.equal(input.value, previous);

  // A change is synced on form submit even without a blur/change event.
  visible.value = '1405/09/13';
  form.fire('submit');
  assert.equal(input.value, expectedGregorian(engine, '1405/09/13'));

  visible.value = '';
  visible.fire('change');
  assert.equal(input.value, '');
});

test('keeps the exporter classes on the hidden Gregorian carrier', () => {
  const input = new FakeElement('input', {
    type: 'date',
    id: 'terawallet-exporter-from-date',
    name: 'terawallet-exporter-from-date',
    class: 'terawallet-exporter-from-date',
    value: '2026-12-05'
  });

  const {engine} = createEnvironment([input]);
  const visible = input.parentNode.children[1];

  assert.equal(input.type, 'hidden');
  assert.equal(input.className, 'terawallet-exporter-from-date');
  assert.equal(input.name, 'terawallet-exporter-from-date');
  assert.equal(input.value, '2026-12-05');
  assert.equal(visible.id, 'terawallet-exporter-from-date-jalali');
  assert.equal(visible.value, expectedJalali(engine, '2026-12-05'));
});

test('handles referral date filters that have no id', () => {
  const input = new FakeElement('input', {
    type: 'date',
    name: 'referral_after',
    value: '2026-11-01'
  });

  const {engine} = createEnvironment([input]);
  const visible = input.parentNode.children[1];

  assert.match(input.id, /^wppd-terawallet-date-\d+$/);
  assert.equal(input.type, 'hidden');
  assert.equal(input.name, 'referral_after');
  assert.equal(visible.id, input.id + '-jalali');
  assert.equal(visible.value, expectedJalali(engine, '2026-11-01'));
});

test('uses the admin separator when configured for admin context', () => {
  const engineSource = fs.readFileSync(path.join(pluginRoot, 'assets/js-admin/jalali-date.js'), 'utf8');
  const engineContext = {window: {}};
  vm.runInNewContext(engineSource, engineContext);

  const input = new FakeElement('input', {
    type: 'date',
    id: 'woo-wallet-statement-from',
    name: 'from',
    value: '2026-12-01'
  });
  const document = {
    readyState: 'complete',
    body: new FakeElement('body'),
    createElement(tag) {
      return new FakeElement(tag);
    },
    querySelectorAll(selector) {
      return selector === 'label[for]' ? [] : [input];
    },
    addEventListener() {}
  };
  document.body.insertBefore(input, null);
  const context = {
    window: {
      WpPdJalaliDate: engineContext.window.WpPdJalaliDate,
      jalaliDatepicker: {startWatch() {}},
      WpPdTeraWalletJalali: {dateSeparator: '-'}
    },
    document,
    console,
    MutationObserver: class {
      observe() {}
    }
  };
  vm.createContext(context);
  vm.runInContext(
    fs.readFileSync(path.join(pluginRoot, 'assets/js-src/terawallet-jalali-date.js'), 'utf8'),
    context
  );

  const visible = input.parentNode.children[1];
  assert.equal(visible.value, '1405-09-10');
});
