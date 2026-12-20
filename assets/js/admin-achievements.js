/* =====================================================================
   assets/js/admin-achievements.js: the achievement edit form
   Character counters, attachment ordering, selected-file names with a size warning,
   an "unsaved changes" warning and double-submit protection.
   ===================================================================== */
(function () {
  "use strict";

  var form = document.getElementById("achievementForm");
  if (!form) {
    return;
  }

  var dirty = false;
  var submitting = false;

  /* ---------- Character counters ---------- */
  document.querySelectorAll("[data-counter-for]").forEach(function (out) {
    var field = document.getElementById(out.getAttribute("data-counter-for"));
    if (!field) {
      return;
    }
    var max = field.maxLength > 0 ? field.maxLength : 0;
    function update() {
      out.textContent = field.value.length + (max ? " / " + max : "");
    }
    field.addEventListener("input", update);
    update();
  });

  /* ---------- Attachment order ---------- */
  var list = document.getElementById("attList");
  if (list) {
    list.addEventListener("click", function (ev) {
      var up = ev.target.closest("[data-shot-up]");
      var down = ev.target.closest("[data-shot-down]");
      if (!up && !down) {
        return;
      }
      var item = ev.target.closest("[data-shot]");
      if (up && item.previousElementSibling) {
        item.parentNode.insertBefore(item, item.previousElementSibling);
      } else if (down && item.nextElementSibling) {
        item.parentNode.insertBefore(item.nextElementSibling, item);
      }
      (up || down).focus();
      dirty = true;
    });
  }

  /* ---------- Names of the selected files (with a size warning) ---------- */
  form
    .querySelectorAll("input[type=file][data-names]")
    .forEach(function (input) {
      var out = document.getElementById(input.getAttribute("data-names"));
      if (!out) {
        return;
      }
      input.addEventListener("change", function () {
        out.textContent = "";
        Array.prototype.forEach.call(input.files || [], function (file) {
          var isPdf = file.type === "application/pdf";
          var limit = (isPdf ? 10 : 5) * 1048576;
          var mb = file.size / 1048576;
          var li = document.createElement("li");
          li.textContent =
            file.name +
            " (" +
            (mb >= 0.1
              ? mb.toFixed(1) + " MB"
              : Math.max(1, Math.round(file.size / 1024)) + " KB") +
            ")";
          if (file.size > limit) {
            li.className = "is-bad";
            li.textContent +=
              " · over " + (isPdf ? "10" : "5") + " MB, it will be rejected";
          }
          out.appendChild(li);
        });
      });
    });

  /* ---------- Unsaved changes + double-submit protection ---------- */
  form.addEventListener("input", function () {
    dirty = true;
  });
  form.addEventListener("change", function () {
    dirty = true;
  });

  window.addEventListener("beforeunload", function (ev) {
    if (dirty && !submitting) {
      ev.preventDefault();
      ev.returnValue = "";
    }
  });

  var buttons = form.querySelectorAll('.pe-savebar button[type="submit"]');
  form.addEventListener("submit", function () {
    submitting = true;
    form.setAttribute("aria-busy", "true");
    // Disable after the browser has collected the form (a disabled button would not send its value)
    window.setTimeout(function () {
      buttons.forEach(function (b) {
        b.disabled = true;
      });
    }, 0);
  });

  window.addEventListener("pageshow", function (ev) {
    if (ev.persisted) {
      submitting = false;
      form.removeAttribute("aria-busy");
      buttons.forEach(function (b) {
        b.disabled = false;
      });
    }
  });
})();
