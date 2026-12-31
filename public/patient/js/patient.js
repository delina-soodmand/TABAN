/**
 * TABAN Patient Panel (پنل کاربری بیمار) — lightweight vanilla JS
 * No framework required. Works with the Blade templates in this package.
 */
(function () {
  "use strict";

  let lastFocusedBeforeModal = null;

  function qsa(selector, root) {
    return Array.prototype.slice.call((root || document).querySelectorAll(selector));
  }

  function qs(selector, root) {
    return (root || document).querySelector(selector);
  }

  /* ------------------------------------------------------------------ *
   * Toast
   * ------------------------------------------------------------------ */
  const toastState = { timer: null, el: null };

  function showToast(message) {
    if (!message) return;

    if (!toastState.el) {
      const el = document.createElement("div");
      el.className = "p-toast";
      el.setAttribute("role", "status");
      el.setAttribute("aria-live", "polite");
      document.body.appendChild(el);
      toastState.el = el;
    }

    toastState.el.textContent = message;
    toastState.el.classList.add("is-visible");

    window.clearTimeout(toastState.timer);
    toastState.timer = window.setTimeout(function () {
      toastState.el.classList.remove("is-visible");
    }, 2200);
  }

  /* ------------------------------------------------------------------ *
   * Mobile drawer (sidebar doubles as off-canvas drawer on < 992px)
   * ------------------------------------------------------------------ */
  function initDrawer() {
    const toggle = qs("[data-drawer-toggle]");
    const sidebar = qs("#patientSidebar");
    const backdrop = qs("[data-drawer-backdrop]");

    if (!toggle || !sidebar) return;

    function setOpen(open) {
      document.body.classList.toggle("drawer-open", open);
      toggle.setAttribute("aria-expanded", open ? "true" : "false");
      if (open) {
        const firstLink = qs("a, button", sidebar);
        if (firstLink) firstLink.focus();
      } else {
        toggle.focus();
      }
    }

    toggle.addEventListener("click", function () {
      setOpen(!document.body.classList.contains("drawer-open"));
    });

    if (backdrop) {
      backdrop.addEventListener("click", function () {
        setOpen(false);
      });
    }

    qsa("[data-drawer-close]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        setOpen(false);
      });
    });

    qsa("a", sidebar).forEach(function (link) {
      link.addEventListener("click", function () {
        closeDrawerSilently(sidebar, toggle);
      });
    });

    document.addEventListener("keydown", function (e) {
      if (e.key === "Escape" && document.body.classList.contains("drawer-open")) {
        setOpen(false);
      }
    });

    window.addEventListener("resize", function () {
      if (window.innerWidth >= 992 && document.body.classList.contains("drawer-open")) {
        closeDrawerSilently(sidebar, toggle);
      }
    });

    document.body.setAttribute("data-drawer-ready", "true");
  }

  function closeDrawerSilently(sidebar, toggle) {
    document.body.classList.remove("drawer-open");
    if (toggle) toggle.setAttribute("aria-expanded", "false");
  }

  /* ------------------------------------------------------------------ *
   * Tabs: [data-tabs] > [data-tab="key"] + [data-tab-panel="key"]
   * ------------------------------------------------------------------ */
  function initTabs() {
    qsa("[data-tabs]").forEach(function (group) {
      const tabs = qsa("[data-tab]", group);
      const panelSelector = group.getAttribute("data-tabs");
      const panels = panelSelector ? qsa(panelSelector + " [data-tab-panel]") : [];
      if (!tabs.length) return;

      function activate(key) {
        tabs.forEach(function (tab) {
          const isMatch = tab.getAttribute("data-tab") === key;
          tab.setAttribute("aria-selected", isMatch ? "true" : "false");
          tab.classList.toggle("is-active", isMatch);
          tab.tabIndex = isMatch ? 0 : -1;
        });

        panels.forEach(function (panel) {
          const isMatch = panel.getAttribute("data-tab-panel") === key;
          panel.hidden = !isMatch;
        });
      }

      tabs.forEach(function (tab, index) {
        tab.addEventListener("click", function () {
          activate(tab.getAttribute("data-tab"));
        });

        tab.addEventListener("keydown", function (e) {
          if (e.key !== "ArrowLeft" && e.key !== "ArrowRight") return;
          e.preventDefault();
          const dir = e.key === "ArrowLeft" ? 1 : -1;
          const next = tabs[(index + dir + tabs.length) % tabs.length];
          next.focus();
          activate(next.getAttribute("data-tab"));
        });
      });

      const initial = tabs.find(function (t) {
        return t.getAttribute("aria-selected") === "true" || t.classList.contains("is-active");
      }) || tabs[0];

      activate(initial.getAttribute("data-tab"));
    });
  }

  /* ------------------------------------------------------------------ *
   * Filter chips: [data-filter-group] > [data-filter="value"]
   * targets inside [data-filter-target-container] > [data-filter-item="value"]
   * ------------------------------------------------------------------ */
  function initFilters() {
    qsa("[data-filter-chip]").forEach(function (chip) {
      chip.addEventListener("click", function () {
        const groupName = chip.getAttribute("data-filter-chip") || "default";
        const value = chip.getAttribute("data-filter-value") || "";
        const group = qs('[data-filter-group="' + groupName + '"]');

        if (group) {
          qsa("[data-filter-chip]", group).forEach(function (c) {
            c.classList.toggle("is-active", c === chip);
            c.setAttribute("aria-pressed", c === chip ? "true" : "false");
          });
        }

        const container = qs('[data-filter-container="' + groupName + '"]');
        if (!container) return;

        qsa("[data-filter-item]", container).forEach(function (item) {
          const itemValue = item.getAttribute("data-filter-item");
          const show = !value || value === "all" || itemValue === value;
          item.hidden = !show;
        });

        const empty = qs("[data-filter-empty]", container.parentNode || document);
        if (empty) {
          const visible = qsa("[data-filter-item]", container).filter(function (i) {
            return !i.hidden;
          });
          empty.hidden = visible.length > 0;
        }
      });
    });
  }

  /* ------------------------------------------------------------------ *
   * Copy tracking / booking code: [data-copy="value"]
   * ------------------------------------------------------------------ */
  function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) {
      return navigator.clipboard.writeText(text);
    }

    return new Promise(function (resolve, reject) {
      try {
        const ta = document.createElement("textarea");
        ta.value = text;
        ta.setAttribute("readonly", "");
        ta.style.position = "fixed";
        ta.style.top = "-1000px";
        ta.style.opacity = "0";
        document.body.appendChild(ta);
        ta.select();
        const ok = document.execCommand("copy");
        document.body.removeChild(ta);
        ok ? resolve() : reject(new Error("copy_failed"));
      } catch (err) {
        reject(err);
      }
    });
  }

  function initCopy() {
    qsa("[data-copy]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        const value = btn.getAttribute("data-copy") || "";
        if (!value) return;
        const message = btn.getAttribute("data-copy-message") || "کد رهگیری کپی شد";

        copyText(value).then(
          function () {
            showToast(message);
          },
          function () {
            showToast("کپی انجام نشد؛ لطفاً کد را دستی یادداشت کنید: " + value);
          }
        );
      });
    });
  }

  /* ------------------------------------------------------------------ *
   * Cancel appointment confirmation modal
   * Trigger: [data-cancel-trigger] with:
   *   data-cancel-code, data-cancel-service, data-cancel-url
   * Modal:  #cancelModal (with [data-modal-close], form#cancelAppointmentForm)
   * ------------------------------------------------------------------ */
  function openModal(modal) {
    if (!modal) return;
    lastFocusedBeforeModal = document.activeElement;
    modal.hidden = false;
    document.body.classList.add("modal-open");
    const focusable = modal.querySelector("button, [href], input, select, textarea");
    if (focusable) focusable.focus();
  }

  function closeModal(modal) {
    if (!modal) return;
    modal.hidden = true;
    document.body.classList.remove("modal-open");
    if (lastFocusedBeforeModal && typeof lastFocusedBeforeModal.focus === "function") {
      lastFocusedBeforeModal.focus();
    }
  }

  function initCancelModal() {
    const modal = qs("#cancelModal");
    if (!modal) return;

    const form = qs("#cancelAppointmentForm", modal);
    const textEl = qs("[data-cancel-target]", modal);
    const reasonField = qs("#cancelReason", modal);
    const errorEl = qs("[data-cancel-error]", modal);
    const stays = document.querySelectorAll("[data-cancel-trigger]");

    stays.forEach(function (trigger) {
      trigger.addEventListener("click", function (e) {
        e.preventDefault();

        const code = trigger.getAttribute("data-cancel-code") || "";
        const service = trigger.getAttribute("data-cancel-service") || "";
        const url = trigger.getAttribute("data-cancel-url") || "";
        const policy = trigger.getAttribute("data-cancel-policy") || "";

        if (textEl) {
          textEl.textContent = "آیا از لغو نوبت " +
            (service ? "«" + service + "» " : "") +
            (code ? "با کد " + code + " " : "") +
            "مطمئن هستید؟" + (policy ? " " + policy : "");
        }

        if (form) {
          form.setAttribute("action", url || "#");
        }

        if (reasonField) reasonField.value = "";
        if (errorEl) errorEl.hidden = true;

        openModal(modal);
      });
    });

    qsa("[data-modal-close]", modal).forEach(function (btn) {
      btn.addEventListener("click", function () {
        closeModal(modal);
      });
    });

    const backdrop = qs("[data-modal-backdrop]", modal);
    if (backdrop) {
      backdrop.addEventListener("click", function () {
        closeModal(modal);
      });
    }

    document.addEventListener("keydown", function (e) {
      if (e.key === "Escape" && !modal.hidden) {
        closeModal(modal);
      }

      if (e.key === "Tab" && !modal.hidden) {
        const focusables = qsa('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])', modal)
          .filter(function (el) { return !el.disabled && el.offsetParent !== null; });
        if (!focusables.length) return;
        const first = focusables[0];
        const last = focusables[focusables.length - 1];
        if (e.shiftKey && document.activeElement === first) {
          e.preventDefault();
          last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
          e.preventDefault();
          first.focus();
        }
      }
    });

    if (form) {
      form.addEventListener("submit", function (e) {
        if (!form.getAttribute("action") || form.getAttribute("action") === "#") {
          e.preventDefault();
          if (errorEl) {
            errorEl.textContent = "این دکمه در پیش‌نمایش غیرفعال است؛ در برنامه واقعی درخواست لغو به سرور ارسال می‌شود.";
            errorEl.hidden = false;
          }
          return;
        }

        const confirmBox = qs("#cancelConfirmCheck", modal);
        if (confirmBox && !confirmBox.checked) {
          e.preventDefault();
          if (errorEl) {
            errorEl.textContent = "برای لغو نوبت، تأیید قوانین لغو را تیک بزنید.";
            errorEl.hidden = false;
          }
          confirmBox.focus();
        }
      });
    }
  }

  /* ------------------------------------------------------------------ *
   * Alert dismiss: [data-alert-close]
   * ------------------------------------------------------------------ */
  function initAlerts() {
    qsa("[data-alert-close]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        const alert = btn.closest(".p-alert");
        if (alert) alert.remove();
      });
    });
  }

  /* ------------------------------------------------------------------ *
   * Native confirm for destructive forms: <form data-confirm="...">
   * ------------------------------------------------------------------ */
  function initConfirm() {
    qsa("form[data-confirm]").forEach(function (form) {
      form.addEventListener("submit", function (e) {
        const message = form.getAttribute("data-confirm") || "آیا از انجام این عملیات مطمئن هستید؟";
        if (!window.confirm(message)) {
          e.preventDefault();
        }
      });
    });

    qsa("a[data-confirm], button[data-confirm]").forEach(function (el) {
      el.addEventListener("click", function (e) {
        const message = el.getAttribute("data-confirm") || "آیا از انجام این عملیات مطمئن هستید؟";
        if (!window.confirm(message)) {
          e.preventDefault();
        }
      });
    });
  }

  /* ------------------------------------------------------------------ *
   * Booking wizard
   * Form: <form data-wizard> containing .wizard-panel[data-step="1..4"]
   * Buttons: [data-wizard-next], [data-wizard-prev]
   * Steps indicator: .wizard-step[data-step-indicator="1..4"]
   * Progress bar: [data-wizard-progress]
   * ------------------------------------------------------------------ */
  function initWizard() {
    qsa("[data-wizard]").forEach(function (form) {
      const panels = qsa(".wizard-panel", form);
      const nextButtons = qsa("[data-wizard-next]", form);
      const prevButtons = qsa("[data-wizard-prev]", form);
      const indicators = qsa("[data-step-indicator]", form);
      const progress = qs("[data-wizard-progress]", form);
      const total = panels.length;
      let current = 1;

      if (!total) return;

      function render() {
        panels.forEach(function (panel) {
          const step = parseInt(panel.getAttribute("data-step"), 10);
          panel.hidden = step !== current;
        });

        indicators.forEach(function (ind) {
          const step = parseInt(ind.getAttribute("data-step-indicator"), 10);
          ind.classList.toggle("is-active", step === current);
          ind.classList.toggle("is-done", step < current);
        });

        if (progress) {
          progress.style.width = Math.round((current / total) * 100) + "%";
        }

        const currentPanel = panels.find(function (p) {
          return parseInt(p.getAttribute("data-step"), 10) === current;
        });

        if (currentPanel) {
          const heading = qs(".wizard-panel-title", currentPanel);
          if (heading && heading.id) heading.focus({ preventScroll: true });
        }
      }

      function validatePanel(panel) {
        // Step 2 requires an explicitly selected slot (hidden input).
        if (parseInt(panel.getAttribute("data-step"), 10) === 2) {
          const slotInput = qs("#selectedSlot", form);
          const slotError = qs("[data-slot-error]", form);
          if (slotInput && !slotInput.value) {
            if (slotError) slotError.hidden = false;
            const firstSlot = qs("[data-slot]:not([disabled]):not([hidden])", panel);
            if (firstSlot) firstSlot.focus();
            return false;
          }
        }

        const fields = qsa("input, select, textarea", panel).filter(function (el) {
          return el.type !== "hidden" && !el.disabled && el.type !== "button" && el.type !== "submit";
        });

        let valid = true;
        let firstInvalid = null;

        fields.forEach(function (field) {
          field.classList.remove("is-invalid");
          if (typeof field.checkValidity === "function" && !field.checkValidity()) {
            valid = false;
            field.classList.add("is-invalid");
            if (!firstInvalid) firstInvalid = field;
          }
        });

        if (firstInvalid) {
          firstInvalid.focus();
          firstInvalid.scrollIntoView({ block: "center", behavior: "smooth" });
        }

        return valid;
      }

      function go(step) {
        current = Math.max(1, Math.min(total, step));
        render();
        form.scrollIntoView({ block: "start", behavior: "smooth" });
      }

      nextButtons.forEach(function (btn) {
        btn.addEventListener("click", function () {
          const panel = panels.find(function (p) {
            return parseInt(p.getAttribute("data-step"), 10) === current;
          });
          if (panel && !validatePanel(panel)) return;
          go(current + 1);
        });
      });

      prevButtons.forEach(function (btn) {
        btn.addEventListener("click", function () {
          go(current - 1);
        });
      });

      // When choosing a service in step 1, update the discount preview in step 4.
      qsa("[data-service-choice]", form).forEach(function (input) {
        input.addEventListener("change", function () {
          qsa(".choice-card", form).forEach(function (card) {
            const radio = qs("input[type='radio']", card);
            card.classList.toggle("is-selected", radio === input);
          });

          const name = input.getAttribute("data-service-name") || "";
          const original = input.getAttribute("data-price-original") || "";
          const discounted = input.getAttribute("data-price-discounted") || "";
          const saving = input.getAttribute("data-price-saving") || "";

          const nameEl = qs("[data-summary-service]", form);
          const originalEl = qs("[data-summary-original]", form);
          const savingEl = qs("[data-summary-saving]", form);
          const totalEl = qs("[data-summary-total]", form);
          const discountedEl = qs("[data-summary-discounted]", form);

          if (nameEl) nameEl.textContent = name;
          if (originalEl) originalEl.textContent = original;
          if (savingEl) savingEl.textContent = saving;
          if (discountedEl) discountedEl.textContent = discounted;
          if (totalEl) totalEl.textContent = discounted;
        });
      });

      // Selecting a slot: only one per form + show hold notice.
      qsa("[data-slot]", form).forEach(function (slot) {
        slot.addEventListener("click", function () {
          if (slot.disabled) return;
          qsa("[data-slot]", form).forEach(function (s) {
            s.classList.remove("is-selected");
            s.setAttribute("aria-pressed", "false");
          });
          slot.classList.add("is-selected");
          slot.setAttribute("aria-pressed", "true");

          const slotInput = qs("#selectedSlot", form);
          if (slotInput) slotInput.value = slot.getAttribute("data-slot") || "";

          const notice = qs("[data-hold-notice]", form);
          if (notice) notice.hidden = false;

          const slotError = qs("[data-slot-error]", form);
          if (slotError) slotError.hidden = true;

          startHoldTimer(form);
        });
      });

      // Selecting a day, show its slots (simple filter by data-day).
      qsa("[data-day]", form).forEach(function (day) {
        day.addEventListener("click", function () {
          const dayKey = day.getAttribute("data-day");
          qsa("[data-day]", form).forEach(function (d) {
            d.classList.toggle("is-selected", d === day);
            d.setAttribute("aria-pressed", d === day ? "true" : "false");
          });
          qsa("[data-slot-day]", form).forEach(function (slot) {
            slot.hidden = slot.getAttribute("data-slot-day") !== dayKey;
          });
        });
      });

      // Prevent real submit while previewing with action="#".
      form.addEventListener("submit", function (e) {
        if (!form.getAttribute("action") || form.getAttribute("action") === "#") {
          e.preventDefault();
          showToast("پیش‌نمایش: اتصال به درگاه پرداخت در برنامه واقعی انجام می‌شود");
        }
      });

      render();
    });
  }

  /* ------------------------------------------------------------------ *
   * Hold timer: [data-hold-timer] with data-hold-seconds="900"
   * ------------------------------------------------------------------ */
  function startHoldTimer(form) {
    const timerEl = qs("[data-hold-timer]", form);
    if (!timerEl || timerEl.getAttribute("data-timer-started") === "true") return;

    const seconds = parseInt(timerEl.getAttribute("data-hold-seconds") || "900", 10);
    let remaining = isNaN(seconds) ? 900 : seconds;

    timerEl.setAttribute("data-timer-started", "true");
    timerEl.hidden = false;

    const digits = qs(".timer-digits", timerEl);
    const expiredText = qs("[data-hold-expired]", form);

    function paint() {
      const mm = String(Math.floor(remaining / 60)).padStart(2, "0");
      const ss = String(remaining % 60).padStart(2, "0");
      if (digits) digits.textContent = mm + ":" + ss;
    }

    paint();

    const interval = window.setInterval(function () {
      remaining -= 1;
      if (remaining <= 0) {
        window.clearInterval(interval);
        timerEl.classList.add("is-expired");
        if (digits) digits.textContent = "۰۰:۰۰";
        timerEl.setAttribute("aria-label", "مهلت نگه‌داشتن نوبت به پایان رسید");
        if (expiredText) expiredText.hidden = false;
        qsa('button[type="submit"]', form).forEach(function (btn) {
          btn.disabled = true;
        });
        return;
      }
      paint();
    }, 1000);
  }

  /* ------------------------------------------------------------------ *
   * Init
   * ------------------------------------------------------------------ */
  document.addEventListener("DOMContentLoaded", function () {
    initDrawer();
    initTabs();
    initFilters();
    initCopy();
    initCancelModal();
    initAlerts();
    initConfirm();
    initWizard();

    window.TabanPatient = {
      showToast: showToast,
      openModal: openModal,
      closeModal: closeModal
    };
  });
})();
