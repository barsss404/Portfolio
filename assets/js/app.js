/* =====================================================================
   assets/js/app.js: shared behavior for every public page
   Mobile menu, theme menu, scroll-spy, scroll reveal, counters, back-to-top.
   Theme switching itself lives in theme.js.
   ===================================================================== */
(function () {
  "use strict";

  var reduce = !!(
    window.matchMedia &&
    window.matchMedia("(prefers-reduced-motion: reduce)").matches
  );
  var header = document.getElementById("siteHeader");
  var toTop = document.getElementById("toTop");
  var navToggle = document.getElementById("navToggle");
  var themeToggle = document.getElementById("themeToggle");
  var themePanel = document.getElementById("themePanel");

  /* ---------- Scroll state (header border, back-to-top visibility) ---------- */
  var ticking = false;
  function onScroll() {
    var y = window.pageYOffset || document.documentElement.scrollTop;
    if (header) {
      header.classList.toggle("is-scrolled", y > 8);
    }
    if (toTop) {
      toTop.classList.toggle("is-visible", y > 600);
    }
    ticking = false;
  }
  window.addEventListener(
    "scroll",
    function () {
      if (!ticking) {
        ticking = true;
        window.requestAnimationFrame(onScroll);
      }
    },
    { passive: true },
  );
  onScroll();

  /* ---------- Mobile navigation ---------- */
  function setNav(open) {
    if (!header || !navToggle) {
      return;
    }
    header.classList.toggle("nav-open", open);
    document.body.classList.toggle("nav-lock", open);
    navToggle.setAttribute("aria-expanded", open ? "true" : "false");
    navToggle.setAttribute("aria-label", open ? "Close menu" : "Open menu");
  }
  if (navToggle && header) {
    navToggle.addEventListener("click", function () {
      setNav(!header.classList.contains("nav-open"));
    });
    document.querySelectorAll("#siteNav a").forEach(function (a) {
      a.addEventListener("click", function () {
        setNav(false);
      });
    });
    window.addEventListener("resize", function () {
      if (window.innerWidth >= 992) {
        setNav(false);
      }
    });
  }

  /* ---------- Theme menu ---------- */
  function setThemeMenu(open) {
    if (!themeToggle || !themePanel) {
      return;
    }
    themePanel.hidden = !open;
    themeToggle.setAttribute("aria-expanded", open ? "true" : "false");
  }
  if (themeToggle && themePanel) {
    themeToggle.addEventListener("click", function (ev) {
      ev.stopPropagation();
      setThemeMenu(themePanel.hidden);
    });
    themePanel.addEventListener("click", function (ev) {
      if (ev.target.closest("[data-theme-set]")) {
        setThemeMenu(false);
      }
    });
    document.addEventListener("click", function (ev) {
      if (!themePanel.hidden && !ev.target.closest("#themeMenu")) {
        setThemeMenu(false);
      }
    });
  }

  /* ---------- Escape closes open menus ---------- */
  document.addEventListener("keydown", function (ev) {
    if (ev.key !== "Escape") {
      return;
    }
    if (themePanel && !themePanel.hidden) {
      setThemeMenu(false);
      themeToggle.focus();
    }
    if (header && header.classList.contains("nav-open")) {
      setNav(false);
      navToggle.focus();
    }
  });

  /* ---------- Back to top ---------- */
  function scrollToTop(ev) {
    ev.preventDefault();
    window.scrollTo({ top: 0, behavior: reduce ? "auto" : "smooth" });
  }
  if (toTop) {
    toTop.addEventListener("click", scrollToTop);
  }
  document.querySelectorAll("[data-scroll-top]").forEach(function (el) {
    el.addEventListener("click", scrollToTop);
  });

  /* ---------- Scroll-spy: highlight the menu link of the section in view ---------- */
  var spyLinks = document.querySelectorAll("[data-spy]");
  var sections = document.querySelectorAll("main > section[id]");
  if (spyLinks.length && sections.length && "IntersectionObserver" in window) {
    var byId = {};
    spyLinks.forEach(function (link) {
      byId[link.getAttribute("data-spy")] = link;
    });

    var spy = new IntersectionObserver(
      function (entries) {
        entries.forEach(function (en) {
          if (!en.isIntersecting) {
            return;
          }
          spyLinks.forEach(function (l) {
            l.classList.remove("is-active");
            l.removeAttribute("aria-current");
          });
          var active = byId[en.target.id];
          if (active) {
            active.classList.add("is-active");
            active.setAttribute("aria-current", "true");
          }
        });
      },
      { rootMargin: "-40% 0px -55% 0px" },
    );

    sections.forEach(function (s) {
      spy.observe(s);
    });
  }

  /* ---------- Animated counters ---------- */
  function runCounter(el) {
    var target = parseFloat(el.getAttribute("data-count"));
    if (isNaN(target)) {
      return;
    }
    var decimals = parseInt(el.getAttribute("data-decimals") || "0", 10);
    var suffix = el.getAttribute("data-suffix") || "";
    var duration = 1400;
    var start = null;

    function step(ts) {
      if (start === null) {
        start = ts;
      }
      var p = Math.min((ts - start) / duration, 1);
      var eased = 1 - Math.pow(1 - p, 3);
      el.textContent = (target * eased).toFixed(decimals) + suffix;
      if (p < 1) {
        window.requestAnimationFrame(step);
      }
    }
    window.requestAnimationFrame(step);
  }

  /* ---------- Scroll reveal + counters (one observer) ---------- */
  var io = null;
  function getObserver() {
    if (io || !("IntersectionObserver" in window)) {
      return io;
    }
    io = new IntersectionObserver(
      function (entries) {
        entries.forEach(function (en) {
          if (!en.isIntersecting) {
            return;
          }
          var el = en.target;
          io.unobserve(el);
          if (el.classList.contains("reveal")) {
            el.classList.add("is-visible");
          }
          if (el.hasAttribute("data-count")) {
            runCounter(el);
          }
        });
      },
      { threshold: 0.15 },
    );
    return io;
  }

  function scan() {
    document
      .querySelectorAll(
        ".reveal:not([data-seen]), [data-count]:not([data-seen])",
      )
      .forEach(function (el) {
        el.setAttribute("data-seen", "1");

        var delay = el.getAttribute("data-reveal-delay");
        if (delay) {
          el.style.setProperty("--reveal-delay", delay);
        }

        // Reduced motion or no IntersectionObserver: show everything immediately
        if (reduce || !getObserver()) {
          if (el.classList.contains("reveal")) {
            el.classList.add("is-visible");
          }
          return;
        }

        if (el.hasAttribute("data-count")) {
          var decimals = parseInt(el.getAttribute("data-decimals") || "0", 10);
          el.textContent =
            (0).toFixed(decimals) + (el.getAttribute("data-suffix") || "");
        }
        io.observe(el);
      });
  }
  scan();

  // Later batches call this after inserting new content (e.g. project filtering)
  window.PortfolioApp = { refresh: scan };
})();
