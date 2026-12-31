/* ==========================================================================
   Taban Medical Imaging — Unified main.js
   صفحات: home / about / blog / blog-detail / contact / team
   ========================================================================== */

(() => {
  const header = document.querySelector(".header-inner");
  const glass = header?.querySelector(".header-glass");
  const menuButton = header?.querySelector(".mobile-menu-button");
  const navigation = header?.querySelector("#main-navigation");
  if (!glass || !menuButton || !navigation || header.dataset.glassReady) return;
  header.dataset.glassReady = "true";

  const mobile = window.matchMedia("(max-width: 767.98px)");
  const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)");
  const items = "[data-header-item]";
  const magneticLimit = 4;
  const touchPressTime = 130;
  const spring = { frequency: 17, damping: 0.78 };
  const controller = new AbortController();
  const { signal } = controller;
  const clamp = (value, min, max) => Math.min(max, Math.max(min, value));

  const state = {
    x: 0, y: 0, width: 0, height: 0, opacity: 0,
    press: 0, shineX: 50, shineY: 34
  };
  const goal = { ...state };
  const velocity = Object.fromEntries(Object.keys(state).map(key => [key, 0]));
  let target = null;
  let pointer = null;
  let bounds = null;
  let container = null;
  let geometryDirty = true;
  let frame = 0;
  let lastTime = 0;
  let navigationTimer = 0;
  let pressTimer = 0;
  const menuOpen = () => menuButton.getAttribute("aria-expanded") === "true";

  function requestFrame() {
    if (!frame) frame = window.requestAnimationFrame(update);
  }

  function focusGlass(item, point = null) {
    if (target !== item) {
      target?.classList.remove("is-glass-target");
      target = item;
      target?.classList.add("is-glass-target");
      geometryDirty = true;
    }
    pointer = point;
    goal.opacity = target ? 1 : 0;
    requestFrame();
  }

  function clearGlass() {
    focusGlass(null);
  }

  function measure() {
    if (geometryDirty) {
      bounds = target?.getBoundingClientRect();
      container = header.getBoundingClientRect();
      geometryDirty = false;
    }
    if (!target || !bounds) return;
    if (!bounds.width || !bounds.height) {
      goal.opacity = 0;
      return;
    }
    const isNavLink = Boolean(target.closest(".primary-links"));
    const inset = isNavLink ? (mobile.matches ? 0 : 10) : 2;
    const motionPointer = pointer && !reducedMotion.matches && !mobile.matches;
    const ratioX = motionPointer ? clamp((pointer.x - bounds.left) / bounds.width, 0, 1) : .5;
    const ratioY = motionPointer ? clamp((pointer.y - bounds.top) / bounds.height, 0, 1) : .34;
    Object.assign(goal, {
      x: bounds.left - container.left - header.clientLeft - inset +
        (motionPointer ? (ratioX - .5) * magneticLimit * 2 : 0),
      y: bounds.top - container.top - header.clientTop - 1 +
        (motionPointer ? (ratioY - .5) * magneticLimit * 2 : 0),
      width: bounds.width + inset * 2,
      height: bounds.height + 2,
      shineX: ratioX * 100,
      shineY: ratioY * 100,
      opacity: 1
    });
    glass.classList.toggle("is-menu-item", isNavLink);
    if (!state.width || state.opacity < .01) {
      for (const key of ["x", "y", "width", "height"]) {
        state[key] = goal[key];
        velocity[key] = 0;
      }
    }
  }

  function update(now) {
    frame = 0;
    measure();
    const time = lastTime ? clamp((now - lastTime) / 1000, 0, .04) : 1 / 60;
    const subdivisions = Math.max(1, Math.ceil(time * 120));
    const dt = time / subdivisions;
    const omega = spring.frequency;
    let moving = false;
    for (const key of Object.keys(state)) {
      if (!reducedMotion.matches) {
        for (let step = 0; step < subdivisions; step++) {
          const acceleration = omega * omega * (goal[key] - state[key]) -
            2 * spring.damping * omega * velocity[key];
          velocity[key] += acceleration * dt;
          state[key] += velocity[key] * dt;
        }
      }
      if (reducedMotion.matches || (Math.abs(goal[key] - state[key]) < .045 && Math.abs(velocity[key]) < .35)) {
        state[key] = goal[key];
        velocity[key] = 0;
      } else {
        moving = true;
      }
    }

    const opacity = clamp(state.opacity, 0, 1);
    const compression = clamp(state.press, 0, 1);
    const stretch = Math.min(Math.abs(velocity.x) * .000065, .075);
    const shrink = (1 - opacity) * .075;
    const styles = glass.style;
    styles.setProperty("--glass-x", `${state.x.toFixed(2)}px`);
    styles.setProperty("--glass-y", `${state.y.toFixed(2)}px`);
    styles.setProperty("--glass-width", `${Math.max(0, state.width).toFixed(2)}px`);
    styles.setProperty("--glass-height", `${Math.max(0, state.height).toFixed(2)}px`);
    styles.setProperty("--glass-opacity", opacity.toFixed(3));
    styles.setProperty("--glass-scale-x", (1 + stretch - shrink - compression * .035).toFixed(4));
    styles.setProperty("--glass-scale-y", (1 - stretch * .35 - shrink - compression * .085).toFixed(4));
    styles.setProperty("--glass-shine-x", `${clamp(state.shineX, 0, 100).toFixed(1)}%`);
    styles.setProperty("--glass-shine-y", `${clamp(state.shineY, 0, 100).toFixed(1)}%`);
    if (moving) {
      lastTime = now;
      requestFrame();
    } else {
      lastTime = 0;
    }
  }

  function setPress(value) {
    goal.press = reducedMotion.matches ? 0 : value;
    requestFrame();
  }

  function setMenu(open) {
    menuButton.setAttribute("aria-expanded", String(open));
    navigation.classList.toggle("is-open", open);
    clearGlass();
  }

  function cancelTimers() {
    window.clearTimeout(navigationTimer);
    window.clearTimeout(pressTimer);
    setPress(0);
  }

  menuButton.addEventListener("click", () => {
    cancelTimers();
    setMenu(!menuOpen());
  }, { signal });

  header.addEventListener("pointermove", event => {
    if (event.pointerType !== "mouse") return;
    const item = event.target.closest(items);
    if (item) focusGlass(item, { x: event.clientX, y: event.clientY });
    else if (pointer) clearGlass();
  }, { passive: true, signal });
  header.addEventListener("pointerleave", () => clearGlass(), { signal });

  header.addEventListener("pointerdown", event => {
    const item = event.target.closest(items);
    if (event.pointerType !== "mouse" || !item || item !== target || event.button !== 0) return;
    window.clearTimeout(pressTimer);
    setPress(1);
  }, { passive: true, signal });
  const release = () => {
    if (!goal.press) return;
    window.clearTimeout(pressTimer);
    pressTimer = window.setTimeout(() => setPress(0), 65);
  };
  window.addEventListener("pointerup", release, { passive: true, signal });
  window.addEventListener("pointercancel", () => setPress(0), { passive: true, signal });

  header.addEventListener("click", event => {
    const link = event.target.closest(`a${items}`);
    if (!link || !mobile.matches || event.defaultPrevented ||
      event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ||
      link.hasAttribute("download") || (link.target && link.target !== "_self")) return;
    if (reducedMotion.matches || !event.detail) {
      setMenu(false);
      return;
    }
    event.preventDefault();
    window.clearTimeout(navigationTimer);
    navigationTimer = window.setTimeout(() => {
      setMenu(false);
      if (link.getAttribute("href").startsWith("#") && window.location.hash === link.hash) {
        document.getElementById(link.hash.slice(1))?.scrollIntoView();
      } else {
        window.location.assign(link.href);
      }
    }, touchPressTime);
  }, { signal });

  document.addEventListener("keydown", event => {
    if (event.key !== "Escape" || !menuOpen()) return;
    cancelTimers();
    setMenu(false);
    menuButton.focus();
  }, { signal });
  document.addEventListener("pointerdown", event => {
    if (menuOpen() && !header.contains(event.target)) {
      cancelTimers();
      setMenu(false);
    }
  }, { passive: true, signal });

  const refresh = () => {
    geometryDirty = true;
    if (target) requestFrame();
  };
  const observer = "ResizeObserver" in window ? new ResizeObserver(refresh) : null;
  for (const item of [header, navigation, ...header.querySelectorAll(items)]) observer?.observe(item);
  document.fonts?.ready.then(refresh);
  window.addEventListener("resize", refresh, { passive: true, signal });
  window.addEventListener("scroll", () => {
    if (pointer) refresh();
  }, { passive: true, signal });
  window.addEventListener("hashchange", clearGlass, { signal });
  mobile.addEventListener("change", () => {
    cancelTimers();
    setMenu(false);
    clearGlass();
  }, { signal });
  reducedMotion.addEventListener("change", () => {
    cancelTimers();
    refresh();
  }, { signal });
  window.addEventListener("pagehide", event => {
    window.clearTimeout(navigationTimer);
    window.clearTimeout(pressTimer);
    window.cancelAnimationFrame(frame);
    frame = 0;
    lastTime = 0;
    if (!event.persisted) {
      observer?.disconnect();
      controller.abort();
    }
  }, { signal });
  window.addEventListener("pageshow", event => {
    if (event.persisted) {
      setMenu(false);
      setPress(0);
      clearGlass();
    }
  }, { signal });

  clearGlass();
})();

(() => {
  /* FAQ shortcuts: دکمه‌ها و لینک‌هایی که یک سؤال مشخص را باز می‌کنند */
  const transportQuestion = document.querySelector("#transport");
  const appointmentLink = document.querySelector(".appointment-link");
  if (transportQuestion && appointmentLink) {
    appointmentLink.addEventListener("click", () => {
      transportQuestion.open = true;
    });
  }

  for (const link of document.querySelectorAll("[data-faq-link]")) {
    link.addEventListener("click", () => {
      const id = link.hash.slice(1);
      const target = id ? document.getElementById(id) : null;
      if (target) target.open = true;
    });
  }
})();

/* --------------------------------------------------------------------------
   2. Blog: pagination + article dialog
   فقط در صفحهٔ وبلاگ اجرا می‌شود.
   -------------------------------------------------------------------------- */
(() => {
  const blogGrid = document.querySelector(".blog-grid");
  if (!blogGrid) return;

  const pageCount = 13;
  const requestedPage = Number(
    new URLSearchParams(window.location.search).get("page")
  );
  const currentPage =
    Number.isInteger(requestedPage) &&
    requestedPage >= 1 &&
    requestedPage <= pageCount
      ? requestedPage
      : 1;

  const pageList = document.querySelector(".page-list");
  const directions = document.querySelector(".page-directions");

  function createPageLink(page, label, className) {
    const link = document.createElement("a");
    link.href = `?page=${page}`;
    link.className = className;
    link.textContent = label;
    return link;
  }

  function renderPagination() {
    if (!pageList || !directions) return;

    const formatNumber = new Intl.NumberFormat("fa-IR");
    const nearbyPages =
      currentPage <= 3
        ? [1, 2, 3, 12, 13]
        : currentPage >= 11
          ? [1, 2, 11, 12, 13]
          : [1, currentPage - 1, currentPage, currentPage + 1, pageCount];

    pageList.replaceChildren();
    directions.replaceChildren();
    let previousPage = 0;

    for (const page of nearbyPages) {
      if (previousPage && page > previousPage + 1) {
        const gap = document.createElement("li");
        gap.className = "page-gap";
        gap.setAttribute("aria-hidden", "true");
        gap.textContent = "...";
        pageList.append(gap);
      }

      const number = formatNumber.format(page);
      const link = createPageLink(page, number, "page-number");
      link.setAttribute("aria-label", `صفحهٔ ${number}`);
      if (page === currentPage) link.setAttribute("aria-current", "page");

      const item = document.createElement("li");
      item.append(link);
      pageList.append(item);
      previousPage = page;
    }

    if (currentPage > 1) {
      const previousLink = createPageLink(
        currentPage - 1,
        "→ قبلی",
        "page-direction"
      );
      previousLink.rel = "prev";
      directions.append(previousLink);
    }
    if (currentPage < pageCount) {
      const nextLink = createPageLink(
        currentPage + 1,
        "بعدی ←",
        "page-direction"
      );
      nextLink.rel = "next";
      directions.append(nextLink);
    }
  }

  // The Figma fixture repeats three articles. Rotate those preview cards on later pages.
  if (currentPage > 1) {
    const articles = Array.from(blogGrid.children);
    if (articles.length) {
      const offset = (currentPage - 1) % articles.length;
      blogGrid.append(...articles.slice(offset), ...articles.slice(0, offset));
    }
  }

  renderPagination();

  const articleDialog = document.querySelector(".article-dialog");
  if (!articleDialog) return;

  const articleBody = articleDialog.querySelector(".article-body");
  let articleTrigger = null;

  blogGrid.addEventListener("click", (event) => {
    const link = event.target.closest("[data-article]");
    if (
      link &&
      !event.metaKey &&
      !event.ctrlKey &&
      !event.shiftKey &&
      !event.altKey
    ) {
      articleTrigger = link;
      if (window.location.hash === link.hash) showArticle();
    }
  });

  function showArticle() {
    const template = document.getElementById(window.location.hash.slice(1));
    if (
      !(template instanceof HTMLTemplateElement) ||
      !template.id.startsWith("article-")
    ) {
      if (articleDialog.open) articleDialog.close();
      return;
    }

    articleBody.replaceChildren(template.content.cloneNode(true));
    if (!articleDialog.open) articleDialog.showModal();
  }

  articleDialog.addEventListener("close", () => {
    if (window.location.hash.startsWith("#article-")) {
      const url = new URL(window.location.href);
      url.hash = "";
      window.history.replaceState(null, "", url);
    }
    articleTrigger?.focus();
    articleTrigger = null;
  });

  window.addEventListener("hashchange", showArticle);
  showArticle();
})();
