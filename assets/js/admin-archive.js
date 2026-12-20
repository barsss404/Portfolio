/* =====================================================================
   assets/js/admin-archive.js: recycle bin bulk selection and confirmations
   ===================================================================== */
(function () {
  "use strict";

  var form = document.getElementById("binForm");
  if (!form) {
    return;
  }

  var all = document.getElementById("selectAll");
  var action = document.getElementById("bulkAction");
  var apply = document.getElementById("bulkApply");
  var count = document.getElementById("bulkCount");
  var checks = Array.prototype.slice.call(
    form.querySelectorAll("[data-row-check]"),
  );

  var refresh = function () {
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
  };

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

    // A row button (restore / delete forever) carries its own confirmation text
    if (sub && sub.hasAttribute("data-confirm")) {
      if (!window.confirm(sub.getAttribute("data-confirm"))) {
        ev.preventDefault();
      }
      return;
    }

    if (
      action &&
      action.value === "delete" &&
      (!sub || sub.id === "bulkApply")
    ) {
      if (
        !window.confirm(
          "Permanently delete the selected items? This cannot be undone.",
        )
      ) {
        ev.preventDefault();
      }
    }
  });

  refresh();
})();
