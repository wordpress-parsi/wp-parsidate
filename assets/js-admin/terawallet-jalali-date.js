/******/ (() => { // webpackBootstrap
/******/ 	"use strict";
/******/ 	var __webpack_modules__ = ({

/***/ "./assets/js-src/terawallet-jalali-date.js"
/*!*************************************************!*\
  !*** ./assets/js-src/terawallet-jalali-date.js ***!
  \*************************************************/
() {

/**
 * Jalali dates for TeraWallet date filters.
 *
 * TeraWallet renders the account statement From/To fields, the admin referral
 * report filters and the admin export filters as native `<input type="date">`
 * inputs. Browsers always show those in the Gregorian calendar, so this script
 * converts each native input into:
 *
 *   - a visible text input showing the Jalali date with the bundled
 *     jalaliDatepicker attached, and
 *   - the original input, now hidden, keeping its name and the Gregorian
 *     `Y-m-d` value that TeraWallet submits and stores.
 *
 * The server side is untouched: dates are still posted and stored Gregorian.
 * TeraWallet's displayed dates already go through date_i18n(), which
 * WP-Parsidate converts globally when `persian_date` is enabled.
 *
 * Requires: jalalidatepicker.min.js + jalali-date.js (WP-Parsidate).
 */


class TeraWalletJalaliDate {
  static DISPLAY_CLASS = 'wppd-terawallet-jalali-input';

  static PROCESSED_ATTR = 'data-wppd-terawallet-processed';

  static SELECTOR = [
    'input[type="date"]#woo-wallet-statement-from',
    'input[type="date"]#woo-wallet-statement-to',
    '.ww-stmt-filter input[type="date"]',
    'input[type="date"]#terawallet-exporter-from-date',
    'input[type="date"]#terawallet-exporter-to-date',
    '.terawallet-exporter input[type="date"]',
    'input[type="date"][name="referral_after"]',
    'input[type="date"][name="referral_before"]',
  ].join(',');

  constructor(settings) {
    this.settings = settings || {};
    this.dateSeparator = this.settings.dateSeparator === '-' ? '-' : '/';
    this.engine = window.WpPdJalaliDate;
    this.picker = window.jalaliDatepicker;
    this.counter = 0;
    this.processed = typeof WeakSet !== 'undefined' ? new WeakSet() : null;
    this.observer = null;
    this.started = false;
  }

  pad2(value) {
    return String(parseInt(value, 10) || 0).padStart(2, '0');
  }

  normalizeDigits(value) {
    return String(value == null ? '' : value)
      .replace(/[۰-۹]/g, (digit) => '۰۱۲۳۴۵۶۷۸۹'.indexOf(digit))
      .replace(/[٠-٩]/g, (digit) => '٠١٢٣٤٥٦٧٨٩'.indexOf(digit));
  }

  toJalali(gy, gm, gd) {
    if (!this.engine) {
      return null;
    }

    try {
      const result = this.engine.toJalaali(gy, gm, gd);
      return {jy: result.jy, jm: result.jm, jd: result.jd};
    } catch (e) {
      return null;
    }
  }

  toGregorian(jy, jm, jd) {
    if (!this.engine) {
      return null;
    }

    try {
      const result = this.engine.toGregorian(jy, jm, jd);
      return {gy: result.gy, gm: result.gm, gd: result.gd};
    } catch (e) {
      return null;
    }
  }

  parseGregorian(value) {
    const match = /^(\d{4})-(\d{1,2})-(\d{1,2})$/.exec(this.normalizeDigits(value).trim());
    if (!match) {
      return null;
    }

    const gy = +match[1];
    const gm = +match[2];
    const gd = +match[3];
    const jalali = this.toJalali(gy, gm, gd);

    if (!jalali) {
      return null;
    }

    // Round-trip validation rejects impossible Gregorian dates such as
    // 2026-02-31, which the arithmetic conversion would otherwise shift.
    const roundTrip = this.toGregorian(jalali.jy, jalali.jm, jalali.jd);
    if (!roundTrip || roundTrip.gy !== gy || roundTrip.gm !== gm || roundTrip.gd !== gd) {
      return null;
    }

    return {gy, gm, gd};
  }

  parseJalali(value) {
    const match = /^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/.exec(this.normalizeDigits(value).trim());
    if (!match) {
      return null;
    }

    const jy = +match[1];
    const jm = +match[2];
    const jd = +match[3];

    if (jm < 1 || jm > 12 || jd < 1 || jd > 31) {
      return null;
    }

    const gregorian = this.toGregorian(jy, jm, jd);
    if (!gregorian) {
      return null;
    }

    const roundTrip = this.toJalali(gregorian.gy, gregorian.gm, gregorian.gd);
    if (!roundTrip || roundTrip.jy !== jy || roundTrip.jm !== jm || roundTrip.jd !== jd) {
      return null;
    }

    return {jy, jm, jd};
  }

  /** Gregorian 'Y-m-d' -> Jalali 'jY<jsep>jM<jsep>jD' (latin digits). */
  gregorianToJalali(value) {
    const gregorian = this.parseGregorian(value);
    if (!gregorian) {
      return '';
    }

    const jalali = this.toJalali(gregorian.gy, gregorian.gm, gregorian.gd);
    if (!jalali) {
      return '';
    }

    return jalali.jy + this.dateSeparator + this.pad2(jalali.jm) + this.dateSeparator + this.pad2(jalali.jd);
  }

  /** Jalali 'jY/jM/jD' or 'jY-jM-jD' (any digits) -> Gregorian 'Y-m-d'. */
  jalaliToGregorian(value) {
    const jalali = this.parseJalali(value);
    if (!jalali) {
      return '';
    }

    const gregorian = this.toGregorian(jalali.jy, jalali.jm, jalali.jd);
    if (!gregorian) {
      return '';
    }

    return gregorian.gy + '-' + this.pad2(gregorian.gm) + '-' + this.pad2(gregorian.gd);
  }

  /**
   * Copy a Gregorian value from the visible Jalali input into the hidden
   * Gregorian input. Unparseable text leaves the previous Gregorian value
   * untouched, so a partially typed value cannot clear a valid filter.
   */
  syncValue(visible, hidden) {
    const raw = this.normalizeDigits(visible.value).trim();

    if (!raw) {
      hidden.value = '';
      return;
    }

    const gregorian = this.jalaliToGregorian(raw);

    if (gregorian) {
      hidden.value = gregorian;
    }
  }

  setupField(original) {
    if (
      !original
      || original.type !== 'date'
      || original.hasAttribute(TeraWalletJalaliDate.PROCESSED_ATTR)
      || (this.processed && this.processed.has(original))
    ) {
      return false;
    }

    if (this.processed) {
      this.processed.add(original);
    }

    original.setAttribute(TeraWalletJalaliDate.PROCESSED_ATTR, '');

    const originalId = original.id || ('wppd-terawallet-date-' + (++this.counter));
    if (!original.id) {
      original.id = originalId;
    }

    const gregorianValue = original.value || original.getAttribute('value') || '';
    const visible = document.createElement('input');

    visible.type = 'text';
    visible.id = originalId + '-jalali';
    visible.className = TeraWalletJalaliDate.DISPLAY_CLASS;
    visible.setAttribute('data-jdp', '');
    visible.setAttribute('data-jdp-only-date', '');
    visible.setAttribute('data-jdp-target-value-input', '#' + originalId);
    visible.setAttribute('data-jdp-target-value-type', 'gregorian');
    visible.setAttribute('autocomplete', 'off');

    const jalaliValue = this.gregorianToJalali(gregorianValue);
    if (jalaliValue) {
      visible.value = jalaliValue;
    }

    ['title', 'placeholder', 'aria-label'].forEach((attribute) => {
      const value = original.getAttribute(attribute);
      if (value) {
        visible.setAttribute(attribute, value);
      }
    });

    if (original.hasAttribute('required')) {
      visible.setAttribute('required', '');
    }

    const min = this.gregorianToJalali(original.getAttribute('min') || '');
    if (min) {
      visible.setAttribute('data-jdp-min-date', min);
    }

    const max = this.gregorianToJalali(original.getAttribute('max') || '');
    if (max) {
      visible.setAttribute('data-jdp-max-date', max);
    }

    // The original input stays in the form as a hidden Gregorian carrier. It
    // keeps its name, id and classes so TeraWallet's exporter script (which
    // reads `.terawallet-exporter-from-date` / `-to-date` by class) still reads
    // the Gregorian value.
    original.type = 'hidden';
    original.value = gregorianValue;
    original.removeAttribute('required');
    original.removeAttribute('min');
    original.removeAttribute('max');
    original.removeAttribute('pattern');

    if (original.parentNode) {
      original.parentNode.insertBefore(visible, original.nextSibling);
    }

    const labels = document.querySelectorAll('label[for]');
    for (let i = 0; i < labels.length; i++) {
      if (labels[i].getAttribute('for') === originalId) {
        labels[i].setAttribute('for', visible.id);
      }
    }

    const sync = () => this.syncValue(visible, original);
    ['change', 'blur', 'keyup'].forEach((eventName) => {
      visible.addEventListener(eventName, sync);
    });

    const form = original.form || visible.form;
    if (form) {
      form.addEventListener('submit', sync);
      form.addEventListener('reset', () => {
        setTimeout(() => {
          visible.value = this.gregorianToJalali(original.value);
        }, 0);
      });
    }

    return true;
  }

  process(root) {
    if (!root) {
      return;
    }

    if (
      root.nodeType === 1
      && root.matches
      && root.matches(TeraWalletJalaliDate.SELECTOR)
    ) {
      this.setupField(root);
    }

    if (!root.querySelectorAll) {
      return;
    }

    const inputs = root.querySelectorAll(TeraWalletJalaliDate.SELECTOR);
    for (let i = 0; i < inputs.length; i++) {
      this.setupField(inputs[i]);
    }
  }

  startWatcher() {
    const selector = [window.WPP_JALALI_SELECTOR, 'input[data-jdp]'].filter(Boolean).join(',');
    const options = {
      selector: selector,
      separatorChars: {
        date: this.dateSeparator,
        between: ' ',
        time: ':',
        targetDate: '-',
        targetBetween: ' ',
        targetTime: ':'
      },
      zIndex: 999999999,
      time: true,
      hasSecond: false,
      persianDigits: this.settings.persianDigits !== false,
      minDate: 'attr',
      maxDate: 'attr',
      targetValueInput: 'attr',
      targetValueType: 'attr'
    };

    if (this.settings.months && this.settings.months.length === 12) {
      options.months = this.settings.months;
    }

    try {
      this.picker.startWatch(options);
    } catch (e) {
      console.warn('[WP-Parsidate] Failed to initialize TeraWallet Jalali datepicker:', e);
    }
  }

  observe() {
    if (this.observer || typeof MutationObserver === 'undefined' || !document.body) {
      return;
    }

    this.observer = new MutationObserver((mutations) => {
      mutations.forEach((mutation) => {
        mutation.addedNodes.forEach((node) => {
          if (!node || node.nodeType !== 1) {
            return;
          }

          // Our own inserted fields are not native date inputs, and the hidden
          // carrier keeps a marker so it is never processed again.
          if (node.hasAttribute && node.hasAttribute(TeraWalletJalaliDate.PROCESSED_ATTR)) {
            return;
          }

          this.process(node);
        });
      });
    });

    this.observer.observe(document.body, {childList: true, subtree: true});
  }

  boot() {
    if (this.started || !this.engine || !this.picker) {
      return;
    }

    this.started = true;
    this.process(document);
    this.startWatcher();
    this.observe();
  }
}

window.WpPdTeraWalletJalaliDate = TeraWalletJalaliDate;
window.wppdTeraWalletJalali = new TeraWalletJalaliDate(window.WpPdTeraWalletJalali);

const bootTeraWalletJalali = () => window.wppdTeraWalletJalali.boot();

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', bootTeraWalletJalali);
} else {
  bootTeraWalletJalali();
}


/***/ }

/******/ 	});
/************************************************************************/
/******/ 	// The module cache
/******/ 	const __webpack_module_cache__ = {};
/******/ 	
/******/ 	// The require function
/******/ 	function __webpack_require__(moduleId) {
/******/ 		// Check if module is in cache
/******/ 		const cachedModule = __webpack_module_cache__[moduleId];
/******/ 		if (cachedModule !== undefined) {
/******/ 			return cachedModule.exports;
/******/ 		}
/******/ 		// Create a new module (and put it into the cache)
/******/ 		const module = __webpack_module_cache__[moduleId] = {
/******/ 			// no module.id needed
/******/ 			// no module.loaded needed
/******/ 			exports: {}
/******/ 		};
/******/ 	
/******/ 		// Execute the module function
/******/ 		if (!(moduleId in __webpack_modules__)) {
/******/ 			delete __webpack_module_cache__[moduleId];
/******/ 			const e = new Error("Cannot find module '" + moduleId + "'");
/******/ 			e.code = 'MODULE_NOT_FOUND';
/******/ 			throw e;
/******/ 		}
/******/ 		__webpack_modules__[moduleId](module, module.exports, __webpack_require__);
/******/ 	
/******/ 		// Return the exports of the module
/******/ 		return module.exports;
/******/ 	}
/******/ 	
/************************************************************************/
/******/ 	/* webpack/runtime/make namespace object */
/******/ 	// define __esModule on exports
/******/ 	__webpack_require__.r = (exports) => {
/******/ 		Object.defineProperties(exports, { [Symbol.toStringTag]: { value: 'Module' }, __esModule: { value: true } });
/******/ 	};
/******/ 	
/************************************************************************/
let __webpack_exports__ = {};
// This entry needs to be wrapped in an IIFE because it needs to be isolated against other modules in the chunk.
(() => {
/*!*******************************************************!*\
  !*** ./assets/js-admin-src/terawallet-jalali-date.js ***!
  \*******************************************************/
__webpack_require__.r(__webpack_exports__);
/* harmony import */ var _js_src_terawallet_jalali_date_js__WEBPACK_IMPORTED_MODULE_0__ = __webpack_require__(/*! ../js-src/terawallet-jalali-date.js */ "./assets/js-src/terawallet-jalali-date.js");


})();

/******/ })()
;