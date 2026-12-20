/* =====================================================================
   assets/js/login.js: show/hide password and a "Signing in…" state on the sign-in form
   ===================================================================== */
(function () {
  "use strict";

  document.querySelectorAll("[data-toggle-password]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      var input = btn.parentNode.querySelector("input");
      var icon = btn.querySelector("i");
      if (!input) {
        return;
      }
      var show = input.type === "password";
      input.type = show ? "text" : "password";
      btn.setAttribute("aria-label", show ? "Hide password" : "Show password");
      if (icon) {
        icon.className = show ? "bi bi-eye-slash" : "bi bi-eye";
      }
    });
  });

  document.querySelectorAll("form.auth-form").forEach(function (form) {
    var button = form.querySelector('button[type="submit"]');
    var label = button ? button.querySelector("[data-label]") : null;

    form.addEventListener("submit", function () {
      // Disable after the browser has collected the form
      window.setTimeout(function () {
        if (button) {
          button.disabled = true;
        }
        if (label) {
          label.textContent = "Signing in…";
        }
      }, 0);
    });

    window.addEventListener("pageshow", function (ev) {
      if (ev.persisted && button) {
        button.disabled = false;
        if (label) {
          label.textContent = "Sign in";
        }
      }
    });
  });
})();
