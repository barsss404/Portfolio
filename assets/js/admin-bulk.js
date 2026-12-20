/* =====================================================================
   assets/js/admin-bulk.js: select-all and bulk actions for any <form data-bulk>
   Markup: [data-bulk-all] checkbox, [data-bulk-row] checkboxes, [data-bulk-action] select,
   [data-bulk-apply] button, [data-bulk-count] text. A submit button with data-confirm
   asks first; choosing "delete" in the select asks first too.
   ===================================================================== */
(function () {
  "use strict";

  document.querySelectorAll("form[data-bulk]").forEach(function (form) {
    var all = form.querySelector("[data-bulk-all]");
    var action = form.querySelector("[data-bulk-action]");
    var apply = form.querySelector("[data-bulk-apply]");
    var count = form.querySelector("[data-bulk-count]");
    var checks = Array.prototype.slice.call(
      form.querySelectorAll("[data-bulk-row]"),
    );

    function refresh() {
      var n = checks.filter(function (c) {
        return c.checked;
      }).length;
      if (all) {
        all.checked = n > 0 && n === checks.length;
        all.indeterminate = n > 0 && n < checks.length;
      }
      if (count) {
        count.textContent = n > 0 ? n + " selected" : "";
      }
      if (apply) {
        apply.disabled = !(n > 0 && action && action.value !== "");
      }
    }

    if (all) {
      all.addEventListener("change", function () {
        checks.forEach(function (c) {
          c.checked = all.checked;
        });
        refresh();
      });
    }
    checks.forEach(function (c) {
      c.addEventListener("change", refresh);
    });
    if (action) {
      action.addEventListener("change", refresh);
    }

    form.addEventListener("submit", function (ev) {
      var sub = ev.submitter || null;

      if (sub && sub.hasAttribute("data-confirm")) {
        if (!window.confirm(sub.getAttribute("data-confirm"))) {
          ev.preventDefault();
        }
        return;
      }
      if (
        action &&
        action.value === "delete" &&
        (!sub || sub.hasAttribute("data-bulk-apply"))
      ) {
        var n = checks.filter(function (c) {
          return c.checked;
        }).length;
        if (
          !window.confirm(
            "Permanently delete the " +
              n +
              " selected item(s)? This cannot be undone.",
          )
        ) {
          ev.preventDefault();
        }
      }
    });

    refresh();
  });
})();
