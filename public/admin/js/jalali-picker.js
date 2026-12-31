/*!
 * TABAN — Jalali (Solar Hijri / شمسی) date picker
 * ---------------------------------------------------------------
 * Pure vanilla JavaScript. Zero dependencies. Zero network/CDN calls.
 * Works completely offline on Windows / WAMP.
 *
 * Usage:
 *   <input type="text" name="booking_date_jalali"
 *          data-jalali-picker
 *          data-target="#booking_date"
 *          data-min-today="true">
 *   <input type="hidden" id="booking_date" name="booking_date" value="">
 *
 * The visible input shows the Jalali date (e.g. 1405/10/11 or ۱۴۰۵/۱۰/۱۱);
 * the hidden input targeted by data-target always receives the Gregorian
 * YYYY-MM-DD value that the Laravel backend validates.
 *
 * Conversion algorithm: Borkowski / jalaali-js (the standard
 * jalCal / g2d / d2g / j2d / d2j math), valid for Jalali years -61..3177.
 */
(function (window, document) {
  'use strict';

  var BREAKS = [-61, 9, 38, 199, 426, 686, 756, 818, 1111, 1181, 1210, 1635, 2060, 2097, 2192, 2262, 2324, 2394, 2456, 3178];
  var WEEKDAYS = ['ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج'];
  var MONTHS = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
  var PERSIAN_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
  var LATIN_DIGITS = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
  var ARABIC_DIGITS = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];

  // ---------------------------------------------------------------------
  // Integer helpers that behave exactly like JS ~~ / Math.trunc (toward 0)
  // ---------------------------------------------------------------------
  function jdiv(a, b) {
    return Math.trunc(a / b);
  }

  function jmod(a, b) {
    return a - Math.trunc(a / b) * b;
  }

  // ---------------------------------------------------------------------
  // Jalali <-> Gregorian conversion (Borkowski / jalaali-js algorithm)
  // ---------------------------------------------------------------------
  function jalCal(jy, withoutLeap) {
    var bl = BREAKS.length;
    var gy = jy + 621;
    var leapJ = -14;
    var jp = BREAKS[0];
    var jm = 0;
    var jump = 0;
    var leap = 0;
    var leapG;
    var march;
    var n;
    var i;

    if (jy < jp || jy >= BREAKS[bl - 1]) {
      throw new Error('Invalid Jalali year ' + jy);
    }

    for (i = 1; i < bl; i += 1) {
      jm = BREAKS[i];
      jump = jm - jp;

      if (jy < jm) {
        break;
      }

      leapJ = leapJ + jdiv(jump, 33) * 8 + jdiv(jmod(jump, 33), 4);
      jp = jm;
    }

    n = jy - jp;
    leapJ = leapJ + jdiv(n, 33) * 8 + jdiv(jmod(n, 33) + 3, 4);

    if (jmod(jump, 33) === 4 && jump - n === 4) {
      leapJ += 1;
    }

    leapG = jdiv(gy, 4) - jdiv((jdiv(gy, 100) + 1) * 3, 4) - 150;
    march = 20 + leapJ - leapG;

    if (!withoutLeap) {
      if (jump - n < 6) {
        n = n - jump + jdiv(jump + 4, 33) * 33;
      }

      leap = jmod(jmod(n + 1, 33) - 1, 4);

      if (leap === -1) {
        leap = 4;
      }
    }

    return { leap: leap, gy: gy, march: march };
  }

  // Julian Day Number for a Gregorian date
  function g2d(gy, gm, gd) {
    var d = jdiv((gy + jdiv(gm - 8, 6) + 100100) * 1461, 4) + jdiv(153 * jmod(gm + 9, 12) + 2, 5) + gd - 34840408;
    d = d - jdiv(jdiv(gy + 100100 + jdiv(gm - 8, 6), 100) * 3, 4) + 752;
    return d;
  }

  // Gregorian date from a Julian Day Number
  function d2g(jdn) {
    var j = 4 * jdn + 139361631;
    j = j + jdiv(jdiv(4 * jdn + 183187720, 146097) * 3, 4) * 4 - 3908;
    var i = jdiv(jmod(j, 1461), 4) * 5 + 308;
    var gd = jdiv(jmod(i, 153), 5) + 1;
    var gm = jmod(jdiv(i, 153), 12) + 1;
    var gy = jdiv(j, 1461) - 100100 + jdiv(8 - gm, 6);

    return { gy: gy, gm: gm, gd: gd };
  }

  // Julian Day Number for a Jalali date
  function j2d(jy, jm, jd) {
    var r = jalCal(jy, true);
    return g2d(r.gy, 3, r.march) + (jm - 1) * 31 - jdiv(jm, 7) * (jm - 7) + jd - 1;
  }

  // Jalali date from a Julian Day Number
  function d2j(jdn) {
    var gy = d2g(jdn).gy;
    var jy = gy - 621;
    var r = jalCal(jy, false);
    var jdn1f = g2d(gy, 3, r.march);
    var jd;
    var jm;
    var k = jdn - jdn1f;

    if (k >= 0) {
      if (k <= 185) {
        jm = 1 + jdiv(k, 31);
        jd = jmod(k, 31) + 1;

        return { jy: jy, jm: jm, jd: jd };
      }

      k -= 186;
    } else {
      jy -= 1;
      k += 179;

      if (r.leap === 1) {
        k += 1;
      }
    }

    jm = 7 + jdiv(k, 30);
    jd = jmod(k, 30) + 1;

    return { jy: jy, jm: jm, jd: jd };
  }

  function jalaliToGregorian(jy, jm, jd) {
    return d2g(j2d(jy, jm, jd));
  }

  function gregorianToJalali(gy, gm, gd) {
    return d2j(g2d(gy, gm, gd));
  }

  function isLeapJalaliYear(jy) {
    return jalCal(jy, false).leap === 0;
  }

  function jalaliMonthLength(jy, jm) {
    if (jm <= 6) {
      return 31;
    }

    if (jm <= 11) {
      return 30;
    }

    return isLeapJalaliYear(jy) ? 30 : 29;
  }

  // ---------------------------------------------------------------------
  // Digit / string helpers
  // ---------------------------------------------------------------------
  function toPersianDigits(value) {
    return String(value === null || value === undefined ? '' : value).replace(/\d/g, function (d) {
      return PERSIAN_DIGITS[parseInt(d, 10)];
    });
  }

  function toLatinDigits(value) {
    var text = String(value === null || value === undefined ? '' : value);

    for (var i = 0; i < 10; i += 1) {
      text = text.split(PERSIAN_DIGITS[i]).join(LATIN_DIGITS[i]);
      text = text.split(ARABIC_DIGITS[i]).join(LATIN_DIGITS[i]);
    }

    return text;
  }

  function pad2(n) {
    return (n < 10 ? '0' : '') + n;
  }

  function formatJalali(j) {
    return j.jy + '/' + pad2(j.jm) + '/' + pad2(j.jd);
  }

  function formatGregorian(g) {
    return g.gy + '-' + pad2(g.gm) + '-' + pad2(g.gd);
  }

  function todayGregorian() {
    var now = new Date();

    return { gy: now.getFullYear(), gm: now.getMonth() + 1, gd: now.getDate() };
  }

  function todayJalali() {
    var t = todayGregorian();

    return gregorianToJalali(t.gy, t.gm, t.gd);
  }

  // Parse a Jalali date typed by the user: 1405/10/11, 1405-10-11, ۱۴۰۵/۱۰/۱۱, 1405/1/5
  function parseJalaliValue(raw) {
    var text = toLatinDigits(raw).trim();

    if (!text) {
      return null;
    }

    text = text.replace(/[.\-]/g, '/').replace(/\s+/g, '');

    var match = text.match(/^(1[2-4]\d{2})\/(\d{1,2})\/(\d{1,2})$/);

    if (!match) {
      return null;
    }

    var jy = parseInt(match[1], 10);
    var jm = parseInt(match[2], 10);
    var jd = parseInt(match[3], 10);

    if (jm < 1 || jm > 12) {
      return null;
    }

    if (jd < 1 || jd > jalaliMonthLength(jy, jm)) {
      return null;
    }

    return { jy: jy, jm: jm, jd: jd };
  }

  // 0 = Saturday (شنبه) ... 6 = Friday (جمعه)
  function jalaliWeekdayIndex(jy, jm, jd) {
    var g = jalaliToGregorian(jy, jm, jd);
    var jsDay = new Date(g.gy, g.gm - 1, g.gd).getDay(); // 0=Sun ... 6=Sat

    return (jsDay + 1) % 7;
  }

  // ---------------------------------------------------------------------
  // Picker widget
  // ---------------------------------------------------------------------
  function JalaliPicker(input) {
    this.input = input;
    this.target = null;

    var targetSelector = input.getAttribute('data-target');

    if (targetSelector) {
      try {
        this.target = document.querySelector(targetSelector);
      } catch (e) {
        this.target = null;
      }
    }

    this.minToday = input.getAttribute('data-min-today') === 'true';
    this.viewJy = 0;
    this.viewJm = 0;

    // Wrap the input so the popup can be positioned relative to it.
    var wrap = document.createElement('div');
    wrap.className = 'jalali-picker-wrap';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);
    this.wrap = wrap;

    var popup = document.createElement('div');
    popup.className = 'jp-popup';
    popup.setAttribute('dir', 'rtl');
    popup.setAttribute('role', 'dialog');
    popup.setAttribute('aria-label', 'تقویم شمسی');
    popup.hidden = true;
    wrap.appendChild(popup);
    this.popup = popup;

    input.classList.add('jalali-picker-input');
    input.setAttribute('autocomplete', 'off');
    input.setAttribute('inputmode', 'numeric');
    input.setAttribute('dir', 'ltr');

    if (!input.getAttribute('placeholder')) {
      input.setAttribute('placeholder', '۱۴۰۵/۱۰/۱۱');
    }

    this.build();

    var self = this;

    input.addEventListener('focus', function () {
      self.open();
    });
    input.addEventListener('click', function () {
      self.open();
    });
    input.addEventListener('input', function () {
      self.onTyping();
    });
    input.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        self.close();
      } else if (e.key === 'Enter') {
        var parsed = parseJalaliValue(input.value);

        if (parsed) {
          e.preventDefault();
          self.applySelection(parsed, true);
        }
      }
    });

    document.addEventListener('mousedown', function (e) {
      if (!popup.hidden && !wrap.contains(e.target)) {
        self.close();
      }
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !popup.hidden) {
        self.close();
      }
    });

    // Sync the hidden input from whatever value was rendered server-side.
    this.syncFromInput();
  }

  JalaliPicker.prototype.build = function () {
    var self = this;

    this.popup.innerHTML =
      '<div class="jp-head">' +
        '<button type="button" class="jp-nav" data-jp-nav="-12" aria-label="سال قبل" title="سال قبل">«</button>' +
        '<button type="button" class="jp-nav" data-jp-nav="-1" aria-label="ماه قبل" title="ماه قبل">‹</button>' +
        '<button type="button" class="jp-title" data-jp-title aria-expanded="false" title="انتخاب سریع ماه و سال">—</button>' +
        '<button type="button" class="jp-nav" data-jp-nav="1" aria-label="ماه بعد" title="ماه بعد">›</button>' +
        '<button type="button" class="jp-nav" data-jp-nav="12" aria-label="سال بعد" title="سال بعد">»</button>' +
      '</div>' +
      '<div class="jp-selectors" data-jp-selectors hidden>' +
        '<select class="jp-select" data-jp-month aria-label="ماه"></select>' +
        '<select class="jp-select" data-jp-year aria-label="سال"></select>' +
      '</div>' +
      '<div class="jp-weekdays" aria-hidden="true">' +
        WEEKDAYS.map(function (d) {
          return '<span class="jp-weekday">' + d + '</span>';
        }).join('') +
      '</div>' +
      '<div class="jp-grid" role="grid"></div>' +
      '<div class="jp-foot">' +
        '<button type="button" class="jp-btn jp-btn-primary" data-jp-action="today">امروز</button>' +
        '<button type="button" class="jp-btn jp-btn-soft" data-jp-action="clear">پاک‌کردن</button>' +
      '</div>';

    // Month options
    var monthSelect = this.popup.querySelector('[data-jp-month]');
    monthSelect.innerHTML = MONTHS.map(function (name, index) {
      return '<option value="' + (index + 1) + '">' + name + '</option>';
    }).join('');

    // Year options (current Jalali year - 60 .. + 20) — filled on open
    this.yearSelect = this.popup.querySelector('[data-jp-year]');
    this.monthSelect = monthSelect;
    this.titleBtn = this.popup.querySelector('[data-jp-title]');
    this.selectors = this.popup.querySelector('[data-jp-selectors]');
    this.grid = this.popup.querySelector('.jp-grid');

    this.popup.addEventListener('click', function (e) {
      var nav = e.target.closest ? e.target.closest('[data-jp-nav]') : null;

      if (nav) {
        e.preventDefault();
        self.shiftMonth(parseInt(nav.getAttribute('data-jp-nav'), 10));
        return;
      }

      if (e.target === self.titleBtn || (e.target.closest && e.target.closest('[data-jp-title]'))) {
        e.preventDefault();
        self.selectors.hidden = !self.selectors.hidden;
        self.titleBtn.setAttribute('aria-expanded', self.selectors.hidden ? 'false' : 'true');
        return;
      }

      var dayBtn = e.target.closest ? e.target.closest('[data-jp-day]') : null;

      if (dayBtn && !dayBtn.disabled) {
        e.preventDefault();
        self.applySelection({
          jy: parseInt(dayBtn.getAttribute('data-jy'), 10),
          jm: parseInt(dayBtn.getAttribute('data-jm'), 10),
          jd: parseInt(dayBtn.getAttribute('data-jd'), 10)
        }, true);
        return;
      }

      var action = e.target.closest ? e.target.closest('[data-jp-action]') : null;

      if (action) {
        e.preventDefault();
        var what = action.getAttribute('data-jp-action');

        if (what === 'today') {
          self.applySelection(todayJalali(), true);
        } else if (what === 'clear') {
          self.clear();
        }
      }
    });

    this.popup.addEventListener('change', function (e) {
      if (e.target === self.monthSelect) {
        self.viewJm = parseInt(self.monthSelect.value, 10);
        self.render();
      } else if (e.target === self.yearSelect) {
        self.viewJy = parseInt(self.yearSelect.value, 10);
        self.render();
      }
    });
  };

  JalaliPicker.prototype.fillYearOptions = function () {
    var current = parseInt(this.yearSelect.value || '0', 10);
    var today = todayJalali();
    var minYear = today.jy - 60;
    var maxYear = today.jy + 20;

    if (current >= minYear && current <= maxYear) {
      this.yearSelect.value = String(this.viewJy);
      return;
    }

    var html = '';

    for (var y = maxYear; y >= minYear; y -= 1) {
      html += '<option value="' + y + '">' + toPersianDigits(y) + '</option>';
    }

    this.yearSelect.innerHTML = html;
    this.yearSelect.value = String(this.viewJy);
  };

  JalaliPicker.prototype.syncFromInput = function () {
    var parsed = parseJalaliValue(this.input.value);

    if (parsed) {
      this.setTarget(parsed);
    }
  };

  JalaliPicker.prototype.setTarget = function (j) {
    if (!this.target) {
      return;
    }

    var g = jalaliToGregorian(j.jy, j.jm, j.jd);
    var value = formatGregorian(g);

    if (this.target.value !== value) {
      this.target.value = value;

      try {
        this.target.dispatchEvent(new Event('change', { bubbles: true }));
        this.target.dispatchEvent(new Event('input', { bubbles: true }));
      } catch (e) {
        // very old browser: ignore custom event dispatch
      }
    }
  };

  JalaliPicker.prototype.clearTarget = function () {
    if (!this.target) {
      return;
    }

    if (this.target.value !== '') {
      this.target.value = '';

      try {
        this.target.dispatchEvent(new Event('change', { bubbles: true }));
      } catch (e) {
        // ignore
      }
    }
  };

  JalaliPicker.prototype.onTyping = function () {
    var parsed = parseJalaliValue(this.input.value);

    if (parsed) {
      this.input.classList.remove('is-invalid');
      this.setTarget(parsed);
    } else {
      this.clearTarget();
    }
  };

  JalaliPicker.prototype.clear = function () {
    this.input.value = '';
    this.input.classList.remove('is-invalid');
    this.clearTarget();
    this.close();
  };

  JalaliPicker.prototype.applySelection = function (j, closeAfter) {
    this.input.value = formatJalali(j);
    this.input.classList.remove('is-invalid');
    this.setTarget(j);
    this.viewJy = j.jy;
    this.viewJm = j.jm;

    if (closeAfter) {
      this.close();
    } else {
      this.render();
    }
  };

  JalaliPicker.prototype.shiftMonth = function (delta) {
    var total = this.viewJy * 12 + (this.viewJm - 1) + delta;
    this.viewJy = Math.floor(total / 12);
    this.viewJm = (total % 12 + 12) % 12 + 1;
    this.render();
  };

  JalaliPicker.prototype.open = function () {
    var selected = parseJalaliValue(this.input.value);
    var base = selected || todayJalali();
    this.viewJy = base.jy;
    this.viewJm = base.jm;
    this.popup.hidden = false;
    this.selectors.hidden = true;
    this.titleBtn.setAttribute('aria-expanded', 'false');
    this.render();

    // If there is not enough room below the input, open upward.
    var wrapRect = this.wrap.getBoundingClientRect();
    var popupHeight = this.popup.offsetHeight || 320;
    var spaceBelow = window.innerHeight - wrapRect.bottom;

    this.popup.classList.toggle('jp-popup-up', spaceBelow < popupHeight + 16 && wrapRect.top > popupHeight + 16);
  };

  JalaliPicker.prototype.close = function () {
    this.popup.hidden = true;
  };

  JalaliPicker.prototype.render = function () {
    var today = todayJalali();
    var selected = parseJalaliValue(this.input.value);
    var todayJdn = j2d(today.jy, today.jm, today.jd);
    var length = jalaliMonthLength(this.viewJy, this.viewJm);
    var lead = jalaliWeekdayIndex(this.viewJy, this.viewJm, 1);

    this.titleBtn.textContent = MONTHS[this.viewJm - 1] + ' ' + toPersianDigits(this.viewJy);

    this.fillYearOptions();
    this.monthSelect.value = String(this.viewJm);
    this.yearSelect.value = String(this.viewJy);

    var html = '';
    var i;

    for (i = 0; i < lead; i += 1) {
      html += '<span class="jp-day jp-day-empty" aria-hidden="true"></span>';
    }

    for (i = 1; i <= length; i += 1) {
      var jdn = j2d(this.viewJy, this.viewJm, i);
      var isPast = this.minToday && jdn < todayJdn;
      var isToday = this.viewJy === today.jy && this.viewJm === today.jm && i === today.jd;
      var isSelected = selected !== null && this.viewJy === selected.jy && this.viewJm === selected.jm && i === selected.jd;
      var classes = 'jp-day';

      if (isToday) {
        classes += ' is-today';
      }

      if (isSelected) {
        classes += ' is-selected';
      }

      if (isPast) {
        classes += ' is-disabled';
      }

      html += '<button type="button" class="' + classes + '"' +
        ' data-jp-day="1" data-jy="' + this.viewJy + '" data-jm="' + this.viewJm + '" data-jd="' + i + '"' +
        (isPast ? ' disabled aria-disabled="true"' : '') +
        (isSelected ? ' aria-current="date"' : '') +
        '>' + toPersianDigits(i) + '</button>';
    }

    var cells = lead + length;
    var remainder = cells % 7;

    if (remainder !== 0) {
      for (i = 0; i < 7 - remainder; i += 1) {
        html += '<span class="jp-day jp-day-empty" aria-hidden="true"></span>';
      }
    }

    this.grid.innerHTML = html;
  };

  // ---------------------------------------------------------------------
  // Bootstrapping
  // ---------------------------------------------------------------------
  function attachAll() {
    var inputs = document.querySelectorAll('[data-jalali-picker]');

    for (var i = 0; i < inputs.length; i += 1) {
      if (!inputs[i].__tabanJalaliPicker) {
        inputs[i].__tabanJalaliPicker = new JalaliPicker(inputs[i]);
      }
    }
  }

  window.TabanJalali = {
    gregorianToJalali: gregorianToJalali,
    jalaliToGregorian: jalaliToGregorian,
    isLeapJalaliYear: isLeapJalaliYear,
    jalaliMonthLength: jalaliMonthLength,
    jalaliWeekdayIndex: jalaliWeekdayIndex,
    parseJalaliValue: parseJalaliValue,
    toPersianDigits: toPersianDigits,
    toLatinDigits: toLatinDigits,
    todayJalali: todayJalali,
    formatJalali: formatJalali,
    formatGregorian: formatGregorian,
    attachAll: attachAll
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', attachAll);
  } else {
    attachAll();
  }
})(window, document);
