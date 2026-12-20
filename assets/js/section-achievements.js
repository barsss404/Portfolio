/* =====================================================================
   assets/js/section-achievements.js: category filter + certificate lightbox
   Uses the native <dialog> element (focus trap and Esc come built in).
   ===================================================================== */
(function () {
  "use strict";

  /* ---------- Category filter ---------- */
  var filters = document.querySelectorAll("[data-ach-filter]");
  var cards = document.querySelectorAll("[data-ach-cat]");

  filters.forEach(function (btn) {
    btn.addEventListener("click", function () {
      var wanted = btn.getAttribute("data-ach-filter");
      filters.forEach(function (b) {
        var on = b === btn;
        b.classList.toggle("is-active", on);
        b.setAttribute("aria-pressed", on ? "true" : "false");
      });
      cards.forEach(function (card) {
        card.hidden = !(
          wanted === "all" || card.getAttribute("data-ach-cat") === wanted
        );
      });
    });
  });

  /* ---------- Lightbox ---------- */
  var triggers = Array.prototype.slice.call(
    document.querySelectorAll("[data-lightbox]"),
  );
  if (!triggers.length) {
    return;
  }

  // Old browsers without <dialog>: just open the image in a new tab
  if (typeof HTMLDialogElement !== "function") {
    triggers.forEach(function (t) {
      t.addEventListener("click", function (ev) {
        ev.preventDefault();
        window.open(t.getAttribute("data-lightbox"), "_blank", "noopener");
      });
    });
    return;
  }

  function icon(cls) {
    var i = document.createElement("i");
    i.className = cls;
    i.setAttribute("aria-hidden", "true");
    return i;
  }
  function button(cls, label, iconClass) {
    var b = document.createElement("button");
    b.type = "button";
    b.className = "lightbox__btn " + cls;
    b.setAttribute("aria-label", label);
    b.appendChild(icon(iconClass));
    return b;
  }

  var dlg = document.createElement("dialog");
  dlg.className = "lightbox";
  dlg.setAttribute("aria-label", "Image viewer");

  var stage = document.createElement("div");
  stage.className = "lightbox__stage";
  var figure = document.createElement("figure");
  figure.className = "lightbox__figure";
  var img = document.createElement("img");
  var caption = document.createElement("figcaption");
  var count = document.createElement("span");
  count.className = "lightbox__count";
  caption.appendChild(document.createElement("span"));
  caption.appendChild(count);
  figure.appendChild(img);
  figure.appendChild(caption);
  stage.appendChild(figure);

  var closeBtn = button("lightbox__btn--close", "Close", "bi bi-x-lg");
  var prevBtn = button(
    "lightbox__btn--prev",
    "Previous image",
    "bi bi-chevron-left",
  );
  var nextBtn = button(
    "lightbox__btn--next",
    "Next image",
    "bi bi-chevron-right",
  );

  dlg.appendChild(stage);
  dlg.appendChild(closeBtn);
  dlg.appendChild(prevBtn);
  dlg.appendChild(nextBtn);
  document.body.appendChild(dlg);

  var list = [];
  var index = 0;
  var opener = null;

  function show() {
    var t = list[index];
    var text = t.getAttribute("data-caption") || "";
    img.src = t.getAttribute("data-lightbox");
    img.alt = text;
    caption.firstChild.textContent = text;
    count.textContent = list.length > 1 ? index + 1 + " / " + list.length : "";
    prevBtn.hidden = nextBtn.hidden = list.length < 2;
  }

  function step(delta) {
    if (list.length < 2) {
      return;
    }
    index = (index + delta + list.length) % list.length;
    show();
  }

  function open(trigger) {
    var group = trigger.getAttribute("data-lightbox-group");
    list = triggers.filter(function (t) {
      return t.getAttribute("data-lightbox-group") === group;
    });
    index = Math.max(0, list.indexOf(trigger));
    opener = trigger;
    show();
    dlg.showModal();
  }

  triggers.forEach(function (t) {
    t.addEventListener("click", function () {
      open(t);
    });
  });

  closeBtn.addEventListener("click", function () {
    dlg.close();
  });
  prevBtn.addEventListener("click", function () {
    step(-1);
  });
  nextBtn.addEventListener("click", function () {
    step(1);
  });

  // Click on the dark area closes the viewer
  dlg.addEventListener("click", function (ev) {
    if (ev.target === dlg || ev.target === stage) {
      dlg.close();
    }
  });

  dlg.addEventListener("keydown", function (ev) {
    if (ev.key === "ArrowLeft") {
      step(-1);
    }
    if (ev.key === "ArrowRight") {
      step(1);
    }
  });

  dlg.addEventListener("close", function () {
    img.removeAttribute("src");
    if (opener) {
      opener.focus();
    }
  });
})();
