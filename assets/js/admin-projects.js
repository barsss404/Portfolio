/* =====================================================================
   assets/js/admin-projects.js: the project edit form
   Slug from title, character counters, extra-link rows, screenshot ordering,
   image previews and an "unsaved changes" warning.
   Everything also works (more simply) without JavaScript.
   ===================================================================== */
(function () {
  "use strict";

  var form = document.getElementById("projectForm");
  if (!form) {
    return;
  }

  var dirty = false;
  var submitting = false;

  /* ---------- Slug follows the title until the slug is edited by hand ---------- */
  var title = document.getElementById("pe-title");
  var slug = document.getElementById("pe-slug");

  function slugify(text) {
    var s = text;
    if (s.normalize) {
      s = s.normalize("NFD").replace(/[\u0300-\u036f]/g, "");
    }
    return s
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, "-")
      .replace(/^-+|-+$/g, "")
      .slice(0, 100);
  }

  if (title && slug) {
    var auto = slug.getAttribute("data-auto") === "1" && slug.value === "";
    title.addEventListener("input", function () {
      if (auto) {
        slug.value = slugify(title.value);
      }
    });
    slug.addEventListener("input", function () {
      auto = slug.value === "";
    });
  }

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

  /* ---------- Extra link rows ---------- */
  var list = document.getElementById("linkList");
  var addBtn = document.getElementById("addLink");
  var tpl = document.getElementById("linkTemplate");

  if (list && addBtn && tpl) {
    var max = parseInt(list.getAttribute("data-max") || "10", 10);

    var rows = function () {
      return list.querySelectorAll("[data-link-row]");
    };
    var refresh = function () {
      addBtn.disabled = rows().length >= max;
    };

    addBtn.addEventListener("click", function () {
      if (rows().length >= max) {
        return;
      }
      var row = tpl.content.firstElementChild.cloneNode(true);
      list.appendChild(row);
      var first = row.querySelector("input");
      if (first) {
        first.focus();
      }
      dirty = true;
      refresh();
    });

    list.addEventListener("click", function (ev) {
      var btn = ev.target.closest("[data-link-remove]");
      if (!btn) {
        return;
      }
      var row = btn.closest("[data-link-row]");
      if (rows().length > 1) {
        row.remove();
      } else {
        row.querySelectorAll("input").forEach(function (input) {
          input.value = "";
        });
      }
      dirty = true;
      refresh();
    });

    refresh();
  }

  /* ---------- Screenshot order ---------- */
  var shots = document.getElementById("shotList");
  if (shots) {
    shots.addEventListener("click", function (ev) {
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

  /* ---------- Thumbnail preview ---------- */
  var thumbInput = document.getElementById("pe-thumb");
  var thumbPreview = document.getElementById("thumbPreview");
  var thumbUrl = null;

  if (thumbInput && thumbPreview) {
    thumbInput.addEventListener("change", function () {
      if (thumbUrl) {
        URL.revokeObjectURL(thumbUrl);
        thumbUrl = null;
      }
      var file = thumbInput.files && thumbInput.files[0];
      if (!file || !/^image\//.test(file.type)) {
        return;
      }
      thumbUrl = URL.createObjectURL(file);
      thumbPreview.textContent = "";
      var img = document.createElement("img");
      img.src = thumbUrl;
      img.alt = "Preview of the new thumbnail";
      thumbPreview.appendChild(img);
    });
  }

  /* ---------- Names of the selected screenshot files (with a size warning) ---------- */
  var shotInput = document.getElementById("pe-shots");
  var shotNames = document.getElementById("shotNames");

  if (shotInput && shotNames) {
    shotInput.addEventListener("change", function () {
      shotNames.textContent = "";
      Array.prototype.forEach.call(shotInput.files || [], function (file) {
        var li = document.createElement("li");
        var mb = file.size / 1048576;
        li.textContent =
          file.name +
          " (" +
          (mb >= 0.1
            ? mb.toFixed(1) + " MB"
            : Math.max(1, Math.round(file.size / 1024)) + " KB") +
          ")";
        if (file.size > 5 * 1048576) {
          li.className = "is-bad";
          li.textContent += " · over 5 MB, it will be rejected";
        }
        shotNames.appendChild(li);
      });
    });
  }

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

  // Coming back with the Back button: make the buttons usable again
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
