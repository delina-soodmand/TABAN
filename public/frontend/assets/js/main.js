/* ==========================================================================
   Taban Medical Imaging — Unified main.js
   صفحات: home / about / blog / blog-detail / contact / team
   ========================================================================== */

(() => {
  const menuButton = document.querySelector(".mobile-menu-button");
  const navigation = document.querySelector("#main-navigation");
  if (!menuButton || !navigation) return;

  const mobileViewport = window.matchMedia("(max-width: 767.98px)");
  const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)");
  const header = document.querySelector(".header-inner");
  const glass = header ? header.querySelector(".header-glass") : null;
  const headerItemSelector = "[data-header-item]";
  const glassTravelTime = 260;

  let glassTarget = null;
  let selectedMobileLink = null;
  let pendingNavigation = 0;

  function showGlass(item) {
    if (!glass || !item || !item.getClientRects().length) return;

    const frame = header.getBoundingClientRect();
    const rect = item.getBoundingClientRect();
    const inset =
      item.closest(".primary-links") && !mobileViewport.matches ? 10 : 0;

    glassTarget?.classList.remove("is-glass-target");
    item.classList.add("is-glass-target");
    glassTarget = item;

    glass.style.setProperty(
      "--glass-x",
      `${rect.left - frame.left - header.clientLeft - inset}px`
    );
    glass.style.setProperty(
      "--glass-y",
      `${rect.top - frame.top - header.clientTop}px`
    );
    glass.style.setProperty("--glass-width", `${rect.width + inset * 2}px`);
    glass.style.setProperty("--glass-height", `${rect.height}px`);
    glass.classList.toggle(
      "is-menu-item",
      Boolean(item.closest(".primary-links"))
    );

    if (!glass.classList.contains("is-visible")) {
      glass.getBoundingClientRect();
      glass.classList.add("is-visible");
    }
  }

  function hideGlass() {
    if (!glass) return;
    glass.classList.remove("is-visible");
    glassTarget?.classList.remove("is-glass-target");
    glassTarget = null;
  }

  function setMenuOpen(isOpen) {
    menuButton.setAttribute("aria-expanded", String(isOpen));
    navigation.classList.toggle("is-open", isOpen);

    if (isOpen) {
      showGlass(selectedMobileLink || menuButton);
    } else if (mobileViewport.matches) {
      hideGlass();
    }
  }

  menuButton.addEventListener("click", () => {
    window.clearTimeout(pendingNavigation);
    setMenuOpen(menuButton.getAttribute("aria-expanded") === "false");
  });

  if (header) {
    header.addEventListener("pointerover", (event) => {
      if (event.pointerType !== "mouse" && event.pointerType !== "pen") return;
      const item = event.target.closest(headerItemSelector);
      if (item && item !== glassTarget) showGlass(item);
    });

    header.addEventListener("pointerleave", (event) => {
      if (event.pointerType === "touch") return;
      const focused = header.querySelector("[data-header-item]:focus-visible");
      if (focused) showGlass(focused);
      else if (
        mobileViewport.matches &&
        navigation.classList.contains("is-open")
      ) {
        showGlass(selectedMobileLink || menuButton);
      } else hideGlass();
    });

    header.addEventListener("focusin", (event) => {
      const item = event.target.closest(headerItemSelector);
      if (item?.matches(":focus-visible")) showGlass(item);
    });

    header.addEventListener("focusout", (event) => {
      if (
        !header.contains(event.relatedTarget) &&
        !navigation.classList.contains("is-open")
      ) {
        hideGlass();
      }
    });

    header.addEventListener("click", (event) => {
      const link = event.target.closest("a[data-header-item]");
      if (!link || !mobileViewport.matches || event.defaultPrevented) return;
      if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey)
        return;

      event.preventDefault();
      window.clearTimeout(pendingNavigation);
      showGlass(link);
      if (navigation.contains(link)) selectedMobileLink = link;

      const followLink = () => {
        setMenuOpen(false);
        const href = link.getAttribute("href") || "";
        if (!href.startsWith("#")) {
          window.location.assign(link.href);
          return;
        }
        const target = document.getElementById(link.hash.slice(1));
        if (!target) return;
        if (window.location.hash === link.hash) target.scrollIntoView();
        else window.location.hash = link.hash;
      };

      if (reducedMotion.matches) followLink();
      else pendingNavigation = window.setTimeout(followLink, glassTravelTime);
    });
  }

  document.addEventListener("keydown", (event) => {
    if (
      event.key === "Escape" &&
      menuButton.getAttribute("aria-expanded") === "true"
    ) {
      window.clearTimeout(pendingNavigation);
      setMenuOpen(false);
      menuButton.focus();
    }
  });

  mobileViewport.addEventListener("change", () => {
    window.clearTimeout(pendingNavigation);
    setMenuOpen(false);
    hideGlass();
  });

  window.addEventListener("resize", () => {
    if (glassTarget) showGlass(glassTarget);
  });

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
        gap.textContent = "…";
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