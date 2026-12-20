/* =====================================================================
   assets/js/theme.js: theme switching without reload.
   The first theme (saved choice, or OS preference) is applied before paint
   by Theme::bootScript(). This file handles clicks and keeps things in sync.
   Any element with data-theme-set="slug" becomes a theme button.
   ===================================================================== */
(function () {
  "use strict";

  var KEY =
    document.documentElement.getAttribute("data-theme-key") ||
    "portfolio-theme";
  var root = document.documentElement;
  var map = {};

  try {
    map = JSON.parse(root.getAttribute("data-theme-map") || "{}");
  } catch (e) {
    map = {};
  }

  function current() {
    return (
      root.getAttribute("data-theme") ||
      root.getAttribute("data-default-theme") ||
      ""
    );
  }

  function stored() {
    try {
      return localStorage.getItem(KEY);
    } catch (e) {
      return null;
    }
  }

  function syncButtons() {
    var cur = current();
    document.querySelectorAll("[data-theme-set]").forEach(function (btn) {
      var on = btn.getAttribute("data-theme-set") === cur;
      btn.setAttribute("aria-pressed", on ? "true" : "false");
      btn.classList.toggle("is-active", on);
    });
  }

  function syncMeta() {
    var meta = document.querySelector('meta[name="theme-color"]');
    if (!meta) {
      return;
    }
    var bg = getComputedStyle(root).getPropertyValue("--bg").trim();
    if (bg) {
      meta.setAttribute("content", bg);
    }
  }

  function setTheme(slug, persist) {
    if (!map[slug]) {
      return;
    }

    root.classList.add("theme-animating");
    root.setAttribute("data-theme", slug);
    root.setAttribute("data-bs-theme", map[slug]);

    if (persist) {
      try {
        localStorage.setItem(KEY, slug);
      } catch (e) {
        /* storage blocked: still works for this visit */
      }
    }

    syncButtons();
    syncMeta();

    window.setTimeout(function () {
      root.classList.remove("theme-animating");
    }, 400);
    document.dispatchEvent(
      new CustomEvent("themechange", {
        detail: { theme: slug, scheme: map[slug] },
      }),
    );
  }

  function osTarget() {
    var target = root.getAttribute("data-default-theme");
    for (var k in map) {
      if (map[k] === "dark") {
        target = k;
        break;
      }
    }
    return target;
  }

  function init() {
    syncButtons();
    syncMeta();

    document.addEventListener("click", function (ev) {
      var btn = ev.target.closest("[data-theme-set]");
      if (!btn) {
        return;
      }
      ev.preventDefault();
      setTheme(btn.getAttribute("data-theme-set"), true);
    });

    // Keep other open tabs in sync
    window.addEventListener("storage", function (ev) {
      if (ev.key === KEY && ev.newValue) {
        setTheme(ev.newValue, false);
      }
    });

    // Follow the OS only while the visitor has not chosen a theme themselves
    if (window.matchMedia && root.getAttribute("data-follow-os") === "1") {
      var mq = window.matchMedia("(prefers-color-scheme: dark)");
      var onChange = function (ev) {
        var saved = stored();
        if (saved && map[saved]) {
          return;
        }
        setTheme(
          ev.matches ? osTarget() : root.getAttribute("data-default-theme"),
          false,
        );
      };
      if (mq.addEventListener) {
        mq.addEventListener("change", onChange);
      }
    }
  }

  window.PortfolioTheme = {
    set: function (slug) {
      setTheme(slug, true);
    },
    get: current,
  };

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();
