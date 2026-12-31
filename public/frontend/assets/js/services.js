(() => {
  const catalog = document.querySelector(".services-catalog");
  const index = catalog?.querySelector(".catalog-index");
  if (!index || index.dataset.catalogReady) return;
  index.dataset.catalogReady = "true";

  const destinations = [...index.querySelectorAll("a[href^='#']")].map(link => ({
    link,
    card: document.getElementById(link.hash.slice(1))
  })).filter(item => item.card);
  if (!destinations.length) return;

  const mobile = window.matchMedia("(max-width: 767.98px)");
  let active = destinations.find(({ link }) => link.hasAttribute("aria-current"));
  let frame = 0;

  function revealLink(link) {
    if (!mobile.matches) return;
    const strip = index.getBoundingClientRect();
    const item = link.getBoundingClientRect();
    const offset = item.left < strip.left ? item.left - strip.left - 6 :
      item.right > strip.right ? item.right - strip.right + 6 : 0;
    if (Math.abs(offset) > 1) index.scrollBy({ left: offset, behavior: "instant" });
  }

  function setActive(destination) {
    if (active === destination) return;
    active?.link.removeAttribute("aria-current");
    active = destination;
    active.link.setAttribute("aria-current", "location");
    revealLink(active.link);
  }

  function detect() {
    frame = 0;
    const boundary = mobile.matches ? index.offsetHeight + 28 :
      Math.min(window.innerHeight * .3, 192);
    let current = destinations[0];
    for (const item of destinations) {
      if (item.card.getBoundingClientRect().top > boundary) break;
      current = item;
    }
    if (window.scrollY + window.innerHeight >= document.documentElement.scrollHeight - 2) {
      current = destinations.at(-1);
    }
    setActive(current);
  }

  function schedule() {
    if (!frame) frame = window.requestAnimationFrame(detect);
  }

  for (const item of destinations) {
    item.link.addEventListener("click", event => {
      if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      setActive(item);
    });
  }
  window.addEventListener("scroll", schedule, { passive: true });
  window.addEventListener("resize", schedule, { passive: true });
  window.addEventListener("pageshow", schedule);
  window.addEventListener("hashchange", () => {
    const destination = destinations.find(item => item.link.hash === window.location.hash);
    if (destination) setActive(destination);
    schedule();
  });
  schedule();
})();
