/* =====================================================================
   assets/js/admin-reviews.js: reviews list bulk selection + response counter
   ===================================================================== */
(function () {
  "use strict";

  /* ---------- Bulk selection ---------- */
  var form = document.getElementById("bulkForm");
  if (form) {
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
      if (action && action.value === "delete") {
        if (
          !window.confirm(
            "Delete the selected reviews? They move to the recycle bin and can be restored for 30 days.",
          )
        ) {
          ev.preventDefault();
        }
      }
    });
    refresh();
  }

  /* ---------- Response character counter ---------- */
  var body = document.getElementById("response-body");
  var counter = document.querySelector('[data-counter-for="response-body"]');
  if (body && counter) {
    var max = body.maxLength > 0 ? body.maxLength : 0;
    var update = function () {
      counter.textContent = body.value.length + (max ? " / " + max : "");
    };
    body.addEventListener("input", update);
    update();
  }
})();
