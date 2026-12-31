(() => {
  const section = document.querySelector("#journey");
  const stage = section?.querySelector(".journey-stage");
  const art = section?.querySelector(".journey-orbit");
  const track = art?.querySelector("[data-journey-track]");
  const progressStroke = art?.querySelector("[data-journey-progress]");
  const motionButton = section?.querySelector("[data-journey-motion]");
  const steps = section ? [...section.querySelectorAll(".journey-step")] : [];
  if (!stage || !art || !track || !progressStroke || !motionButton || steps.length !== 5 ||
    section.dataset.journeyReady) return;
  section.dataset.journeyReady = "true";

  // These coordinates belong to the existing 1440 × 788 illustration.
  const viewBox = { width: 1440, height: 788 };
  const desktop = window.matchMedia("(min-width: 1024px) and (min-height: 640px)");
  const touchOnly = window.matchMedia("(pointer: coarse) and (hover: none)");
  const reduced = window.matchMedia("(prefers-reduced-motion: reduce)");
  const preferenceKey = "taban:journey-motion";
  const motion = {
    scrollViewports: 1.6875,
    activeSlot: .515,
    slotSpacing: .077,
    stageHeight: 788,
    innerDegrees: 27,
    outerDegrees: -18,
    corePulse: .035,
    logoPulse: .14,
    logoDegrees: 14,
    logoCenterX: 28.5,
    logoCenterY: 29.5,
    orbitCenterX: 190.5,
    orbitCenterY: 192.5
  };
  const sampleCount = 240;
  const path = [];
  const core = art.querySelector("[data-orbit-core]");
  const logo = art.querySelector("[data-orbit-logo]");
  const orbitLayers = [...art.querySelectorAll("[data-orbit-layer]")];
  const controller = new AbortController();
  const { signal } = controller;
  const clamp = (value, min = 0, max = 1) => Math.min(max, Math.max(min, value));
  const mix = (from, to, amount) => from + (to - from) * amount;
  const ease = value => value * value * (3 - 2 * value);
  let mode = "";
  let active = -1;
  let nearby = true;
  let frame = 0;
  let stageHeight = 0;
  let pinTop = 0;
  let scrollDistance = 0;
  let projection;
  let previousProgress = 0;
  let lastTime = 0;
  let momentum = 0;
  let initialized = false;
  let motionRequested = false;

  try {
    motionRequested = window.sessionStorage.getItem(preferenceKey) === "enabled";
  } catch {
    // The control still works when storage is unavailable.
  }

  function requestFrame() {
    if (!frame) frame = window.requestAnimationFrame(update);
  }

  function setActive(index) {
    if (active === index) return;
    steps[active]?.removeAttribute("aria-current");
    active = index;
    steps[index]?.setAttribute("aria-current", "step");
  }

  function reset() {
    active = -1;
    momentum = 0;
    lastTime = 0;
    initialized = false;
    for (const step of steps) {
      step.removeAttribute("aria-current");
      for (const property of [
        "--journey-step-x", "--journey-step-y", "--journey-number-scale",
        "--journey-number-opacity", "--journey-accent", "--journey-copy-opacity",
        "--journey-copy-x"
      ]) step.style.removeProperty(property);
    }
    section.style.removeProperty("--journey-heading-y");
    section.style.removeProperty("--journey-heading-opacity");
  }

  function measure() {
    const canPin = desktop.matches && !touchOnly.matches;
    const quiet = reduced.matches && !motionRequested;
    const nextMode = quiet ? "quiet" : (canPin ? "orbit" : "flow");
    motionButton.hidden = !reduced.matches;
    if (reduced.matches) {
      motionButton.textContent = quiet ? "فعال‌کردن انیمیشن" : "توقف انیمیشن";
    }
    if (nextMode !== mode) {
      reset();
      mode = nextMode;
      section.classList.toggle("is-orbital", mode === "orbit");
      section.classList.toggle("is-flowing", mode === "flow");
      section.classList.toggle("is-quiet", mode === "quiet");
    }
    if (mode === "orbit") {
      const viewportHeight = window.innerHeight;
      stageHeight = Math.min(motion.stageHeight, viewportHeight);
      pinTop = Math.max(0, (viewportHeight - stageHeight) / 2);
      scrollDistance = viewportHeight * motion.scrollViewports;
      section.style.setProperty("--journey-stage-height", `${stageHeight}px`);
      section.style.setProperty("--journey-pin-top", `${pinTop}px`);
      section.style.setProperty("--journey-scroll-distance", `${scrollDistance}px`);

      const width = stage.clientWidth;
      const scale = Math.min(width / viewBox.width, stageHeight / viewBox.height, 1);
      projection = {
        scale,
        x: (width - viewBox.width * scale) / 2,
        y: (stageHeight - viewBox.height * scale) / 2
      };
      if (!path.length) {
        const length = track.getTotalLength();
        for (let i = 0; i <= sampleCount; i++) {
          path.push(track.getPointAtLength(length * i / sampleCount));
        }
      }
    }
    requestFrame();
  }

  function project(position) {
    const point = clamp(position) * sampleCount;
    const index = Math.min(sampleCount - 1, Math.floor(point));
    const fraction = point - index;
    const start = path[index];
    const end = path[index + 1];
    return {
      x: projection.x + mix(start.x, end.x, fraction) * projection.scale,
      y: projection.y + mix(start.y, end.y, fraction) * projection.scale
    };
  }

  function paintStep(step, distance, introduction, offset) {
    const near = ease(clamp(1 - distance));
    const far = ease(clamp(distance - 1));
    const arrival = .87 + introduction * .13;
    step.style.setProperty("--journey-number-scale", (mix(.95, 1.1, near) - far * .10).toFixed(3));
    step.style.setProperty("--journey-number-opacity", (introduction * mix(.72, 1, near)).toFixed(3));
    step.style.setProperty("--journey-accent", `${Math.round(mix(38, 100, near))}%`);
    step.style.setProperty("--journey-copy-opacity", (mix(.78, 1, near) * arrival).toFixed(3));
    step.style.setProperty("--journey-copy-x", `${offset.toFixed(2)}px`);
  }

  function drawOrbit(progress, entrance) {
    const entry = ease(entrance);
    const phase = progress * (steps.length - 1);
    const activeStep = Math.round(phase);
    setActive(activeStep);
    for (const [index, step] of steps.entries()) {
      const distance = index - phase;
      const point = project(motion.activeSlot + distance * motion.slotSpacing);
      const reveal = ease(clamp((entrance - index * .085) / .62));
      step.style.setProperty("--journey-step-x", `${point.x.toFixed(2)}px`);
      step.style.setProperty("--journey-step-y", `${point.y.toFixed(2)}px`);
      paintStep(step, Math.abs(distance), reveal, momentum * 7 * clamp(1 - Math.abs(distance) / 2));
    }

    const headingEntry = ease(clamp((entrance - .05) / .67));
    section.style.setProperty("--journey-heading-opacity", headingEntry.toFixed(3));
    section.style.setProperty("--journey-heading-y", `${((1 - headingEntry) * 18).toFixed(2)}px`);
    track.style.strokeDashoffset = (1 - entry).toFixed(4);
    progressStroke.style.strokeDashoffset = (1 - Math.min(entry, .14 * entry + progress * .86)).toFixed(4);

    const { orbitCenterX: cx, orbitCenterY: cy } = motion;
    const swing = Math.sin(Math.PI * phase);
    const pulse = swing ** 2;
    const scale = .9 + .1 * entry + pulse * motion.corePulse;
    core?.setAttribute("transform", `translate(${cx} ${cy}) scale(${scale.toFixed(4)}) translate(${-cx} ${-cy})`);
    if (logo) {
      const { logoCenterX: x, logoCenterY: y, logoDegrees, logoPulse } = motion;
      const logoScale = .92 + .08 * entry + pulse * logoPulse;
      const angle = swing * logoDegrees - (1 - entry) * 8 + momentum * 3;
      logo.setAttribute(
        "transform",
        `translate(${x} ${y}) rotate(${angle.toFixed(3)}) scale(${logoScale.toFixed(4)}) translate(${-x} ${-y})`
      );
    }
    for (const layer of orbitLayers) {
      const speed = layer.dataset.orbitLayer === "inner" ? motion.innerDegrees :
        layer.dataset.orbitLayer === "outer" ? motion.outerDegrees : Number(layer.dataset.orbitSpeed);
      const degrees = (progress * speed + (entry - 1) * speed * .13 + momentum * speed * .045);
      layer.setAttribute("transform", `rotate(${degrees.toFixed(3)} ${cx} ${cy})`);
      layer.style.opacity = (.12 + entry * .88).toFixed(3);
    }
  }

  function drawFlow() {
    const line = window.innerHeight * .56;
    const centers = steps.map(step => {
      const rect = step.getBoundingClientRect();
      return rect.top + rect.height / 2;
    });
    const next = centers.findIndex(center => center > line);
    let phase = steps.length - 1;
    if (next === 0) phase = 0;
    else if (next > 0) {
      const start = centers[next - 1];
      phase = next - 1 + clamp((line - start) / Math.max(1, centers[next] - start));
    }
    setActive(Math.round(phase));
    if (mode === "quiet") return;
    for (const [index, step] of steps.entries()) {
      paintStep(step, Math.abs(index - phase), 1, 0);
    }
  }

  function update(now) {
    frame = 0;
    if (mode !== "orbit") {
      drawFlow();
      return;
    }

    const top = section.getBoundingClientRect().top;
    const height = window.innerHeight;
    const progress = clamp((pinTop - top) / scrollDistance);
    const entry = clamp((height - top) / Math.max(1, height - pinTop));
    const elapsed = lastTime ? clamp((now - lastTime) / 1000, .008, .05) : 1 / 60;
    const speed = initialized ? clamp((progress - previousProgress) / elapsed * .52, -1, 1) : 0;
    momentum = mix(momentum, speed, 1 - Math.exp(-elapsed * 15));
    if (Math.abs(momentum) < .008) momentum = 0;
    previousProgress = progress;
    lastTime = now;
    initialized = true;
    drawOrbit(progress, entry);
    if (momentum && nearby) requestFrame();
  }

  const visibility = "IntersectionObserver" in window ? new IntersectionObserver(([entry]) => {
    nearby = entry.isIntersecting;
    requestFrame();
  }, { rootMargin: "40% 0px" }) : null;
  visibility?.observe(section);
  const observer = "ResizeObserver" in window ? new ResizeObserver(measure) : null;
  observer?.observe(stage);
  window.addEventListener("scroll", () => {
    if (nearby) requestFrame();
  }, { passive: true, signal });
  window.addEventListener("resize", measure, { passive: true, signal });
  window.addEventListener("hashchange", requestFrame, { signal });
  motionButton.addEventListener("click", () => {
    const before = motionButton.getBoundingClientRect().top;
    motionRequested = !motionRequested;
    try {
      if (motionRequested) window.sessionStorage.setItem(preferenceKey, "enabled");
      else window.sessionStorage.removeItem(preferenceKey);
    } catch {
      // Respect the choice for the current page even without storage.
    }
    measure();
    const delta = motionButton.getBoundingClientRect().top - before;
    if (Math.abs(delta) > 2) {
      window.scrollTo({ top: Math.max(0, window.scrollY + delta), behavior: "instant" });
    }
  }, { signal });
  for (const query of [desktop, touchOnly, reduced]) query.addEventListener("change", measure, { signal });
  window.addEventListener("pagehide", event => {
    window.cancelAnimationFrame(frame);
    frame = 0;
    lastTime = 0;
    if (!event.persisted) {
      visibility?.disconnect();
      observer?.disconnect();
      controller.abort();
    }
  }, { signal });
  window.addEventListener("pageshow", event => {
    if (event.persisted) {
      initialized = false;
      momentum = 0;
      measure();
    }
  }, { signal });
  measure();
})();
