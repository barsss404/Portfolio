/* =====================================================================
   assets/js/admin.js: mobile sidebar, theme menu, confirm prompts (all admin pages)
   Theme switching itself lives in theme.js.
   ===================================================================== */
(function () {
  "use strict";

  var body = document.body;
  var menuBtn = document.getElementById("admMenu");
  var sidebar = document.getElementById("admSidebar");
  var overlay = document.getElementById("admOverlay");
  var themeToggle = document.getElementById("admThemeToggle");
  var themePanel = document.getElementById("admThemePanel");

  /* ---------- Mobile sidebar ---------- */
  function setNav(open) {
    if (!menuBtn || !sidebar) {
      return;
    }
    body.classList.toggle("adm-nav-open", open);
    menuBtn.setAttribute("aria-expanded", open ? "true" : "false");
    menuBtn.setAttribute("aria-label", open ? "Close menu" : "Open menu");
    if (overlay) {
      overlay.hidden = !open;
    }
  }

  if (menuBtn && sidebar) {
    menuBtn.addEventListener("click", function () {
      setNav(!body.classList.contains("adm-nav-open"));
    });
    if (overlay) {
      overlay.addEventListener("click", function () {
        setNav(false);
      });
    }
    sidebar.querySelectorAll("a").forEach(function (a) {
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
      if (!themePanel.hidden && !ev.target.closest("#admThemeMenu")) {
        setThemeMenu(false);
      }
    });
  }

  /* ---------- Escape closes whatever is open ---------- */
  document.addEventListener("keydown", function (ev) {
    if (ev.key !== "Escape") {
      return;
    }
    if (themePanel && !themePanel.hidden) {
      setThemeMenu(false);
      themeToggle.focus();
    }
    if (body.classList.contains("adm-nav-open")) {
      setNav(false);
      if (menuBtn) {
        menuBtn.focus();
      }
    }
  });

  /* ---------- Confirm before risky forms: <form data-confirm="Delete this?"> ---------- */
  document.addEventListener("submit", function (ev) {
    var form = ev.target;
    if (form && form.matches && form.matches("form[data-confirm]")) {
      if (!window.confirm(form.getAttribute("data-confirm"))) {
        ev.preventDefault();
      }
    }
  });
})();
