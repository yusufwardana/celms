document.addEventListener("DOMContentLoaded", () => {
  document.querySelectorAll("img[data-book-cover]").forEach((image) => {
    const showGeneratedCover = () => {
      image.hidden = true;
      const fallback = image.previousElementSibling;
      if (fallback) fallback.hidden = false;
    };
    image.addEventListener("error", showGeneratedCover);
    if (image.complete && image.naturalWidth === 0) showGeneratedCover();
  });
  if ("serviceWorker" in navigator) {
    navigator.serviceWorker.register("/service-worker.js").catch(() => {});
  }

  const installButton = document.getElementById("celmsInstallButton");
  let deferredInstallPrompt = null;
  window.addEventListener("beforeinstallprompt", (event) => {
    event.preventDefault();
    deferredInstallPrompt = event;
    if (installButton) installButton.hidden = false;
  });
  installButton?.addEventListener("click", async () => {
    if (!deferredInstallPrompt) return;
    deferredInstallPrompt.prompt();
    await deferredInstallPrompt.userChoice;
    deferredInstallPrompt = null;
    installButton.hidden = true;
  });
  window.addEventListener("appinstalled", () => {
    if (installButton) installButton.hidden = true;
  });

  const navbar = document.getElementById("libraryNavbar");
  const links = document.querySelectorAll(".library-navbar .nav-link");
  const revealItems = document.querySelectorAll(".reveal");
  const menu = document.getElementById("mainMenu");
  const reduceMotion = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

  /* ===== Navbar solid + active link (throttle via requestAnimationFrame) ===== */
  const setNavbarState = () => {
    navbar?.classList.toggle("is-solid", window.scrollY > 24);
  };

  const setActiveLink = () => {
    const currentPosition = window.scrollY + 130;
    links.forEach((link) => {
      const href = link.getAttribute("href");
      if (!href) return;
      const url = new URL(href, window.location.href);
      if (url.origin !== window.location.origin || url.pathname !== window.location.pathname || !url.hash) return;
      const section = document.getElementById(decodeURIComponent(url.hash.slice(1)));
      if (!section) return;
      const active = section.offsetTop <= currentPosition && section.offsetTop + section.offsetHeight > currentPosition;
      link.classList.toggle("active", active);
    });
  };

  // Throttle scroll melalui requestAnimationFrame (Design Taste: hindari reflow tiap scroll).
  let ticking = false;
  const onScroll = () => {
    if (ticking) return;
    ticking = true;
    window.requestAnimationFrame(() => {
      setNavbarState();
      setActiveLink();
      ticking = false;
    });
  };
  window.addEventListener("scroll", onScroll, { passive: true });

  // Tutup menu mobile saat link diklik.
  links.forEach((link) => {
    link.addEventListener("click", () => {
      const collapse = window.bootstrap && menu
        ? bootstrap.Collapse.getOrCreateInstance(menu, { toggle: false }) : null;
      if (!collapse) return;
      if (menu.classList.contains("collapsing")) {
        menu.addEventListener("shown.bs.collapse", () => collapse.hide(), { once: true });
      } else {
        collapse.hide();
      }
    });
  });

  /* ===== Reveal on scroll (IntersectionObserver) ===== */
  if ("IntersectionObserver" in window && !reduceMotion) {
    document.documentElement.classList.add("js-reveal");
    const observer = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add("is-visible");
          observer.unobserve(entry.target);
        }
      });
    }, { threshold: 0.12 });

    revealItems.forEach((item) => observer.observe(item));
  } else {
    revealItems.forEach((item) => item.classList.add("is-visible"));
  }

  /* ===== Animated counters ===== */
  const counters = document.querySelectorAll("[data-count-target]");
  const animateCounter = (el) => {
    const target = parseInt(el.getAttribute("data-count-target"), 10) || 0;
    const suffix = el.getAttribute("data-count-suffix") || "";
    if (reduceMotion || target === 0) {
      if (target) el.textContent = target.toLocaleString("id-ID") + suffix;
      return;
    }
    const duration = 1400;
    let startTime = null;
    const step = (timestamp) => {
      if (startTime === null) startTime = timestamp;
      const progress = Math.min((timestamp - startTime) / duration, 1);
      // ease-out cubic
      const eased = 1 - Math.pow(1 - progress, 3);
      el.textContent = Math.round(eased * target).toLocaleString("id-ID") + suffix;
      if (progress < 1) window.requestAnimationFrame(step);
    };
    window.requestAnimationFrame(step);
  };

  if ("IntersectionObserver" in window) {
    const counterObserver = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          animateCounter(entry.target);
          counterObserver.unobserve(entry.target);
        }
      });
    }, { threshold: 0.5 });
    counters.forEach((c) => counterObserver.observe(c));
  } else {
    counters.forEach(animateCounter);
  }

  /* ===== Gallery lightbox ===== */
  const lightbox = document.getElementById("galleryLightbox");
  const lightboxImage = document.getElementById("lightboxImage");
  const lightboxClose = document.getElementById("lightboxClose");
  const galleryItems = document.querySelectorAll("[data-lightbox-src]");
  let previousFocus = null;

  const openLightbox = (src, alt) => {
    if (!lightbox || !lightboxImage) return;
    previousFocus = document.activeElement;
    lightboxImage.src = src;
    lightboxImage.alt = alt || "Pratinjau foto galeri";
    lightbox.classList.add("is-open");
    document.body.style.overflow = "hidden";
    lightboxClose?.focus();
  };

  const closeLightbox = () => {
    if (!lightbox) return;
    lightbox.classList.remove("is-open");
    lightboxImage.removeAttribute("src");
    document.body.style.overflow = "";
    previousFocus?.focus();
  };

  galleryItems.forEach((item) => {
    const src = item.getAttribute("data-lightbox-src");
    const img = item.querySelector("img");
    const alt = img ? img.alt : "";
    item.addEventListener("click", () => openLightbox(src, alt));
    item.addEventListener("keydown", (e) => {
      if (e.key === "Enter" || e.key === " ") {
        e.preventDefault();
        openLightbox(src, alt);
      }
    });
  });

  lightboxClose?.addEventListener("click", closeLightbox);
  lightbox?.addEventListener("click", (e) => {
    if (e.target === lightbox) closeLightbox();
  });
  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape" && lightbox?.classList.contains("is-open")) closeLightbox();
    if (e.key === "Tab" && lightbox?.classList.contains("is-open")) {
      e.preventDefault();
      lightboxClose?.focus();
    }
  });

  // Inisialisasi awal.
  setNavbarState();
  setActiveLink();
});
