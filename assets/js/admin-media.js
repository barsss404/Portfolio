/* =====================================================================
   assets/js/admin-media.js: media library page
   "New folder" field, names of the selected files, select-on-click address boxes.
   ===================================================================== */
(function () {
  "use strict";

  /* ---------- New folder name box ---------- */
  var choice = document.getElementById("mu-folder");
  var newName = document.getElementById("mu-new");
  if (choice && newName) {
    var sync = function () {
      var isNew = choice.value === "__new";
      newName.hidden = !isNew;
      newName.required = isNew;
      if (isNew) {
        newName.focus();
      }
    };
    choice.addEventListener("change", sync);
    sync();
  }

  /* ---------- Names + sizes of the selected files ---------- */
  var input = document.getElementById("mu-files");
  var names = document.getElementById("muNames");
  if (input && names) {
    input.addEventListener("change", function () {
      names.textContent = "";
      Array.prototype.forEach.call(input.files || [], function (file) {
        var isPdf = file.type === "application/pdf";
        var limit = (isPdf ? 10 : 5) * 1048576;
        var li = document.createElement("li");
        var mb = file.size / 1048576;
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
        names.appendChild(li);
      });
    });
  }

  /* ---------- Click an address box to select all of it ---------- */
  document.addEventListener("focusin", function (ev) {
    var el = ev.target;
    if (el && el.matches && el.matches("input[data-select]")) {
      el.select();
    }
  });
})();
