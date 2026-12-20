/* =====================================================================
   assets/js/section-work.js (Batches 28-29)
   1. "See more / See less" on long text      2. "Show earlier roles" in the timeline
   3. Achievements slider (auto-scrolls, pauses on touch) + details window
   4. "See all feedback" window
   Everything degrades to the full content when JavaScript is off.
   ===================================================================== */
(function () {
  "use strict";

  var reduce = !!(
    window.matchMedia &&
    window.matchMedia("(prefers-reduced-motion: reduce)").matches
  );

  /* ---------- 1. See more ---------- */
  function measure(box) {
    var body = box.querySelector(".clamp__body");
    var btn = box.querySelector(".clamp__btn");
    if (!body || !btn) {
      return;
    }
    if (box.classList.contains("is-open")) {
      btn.hidden = false;
      return;
    }
    if (body.clientHeight === 0 && body.scrollHeight === 0) {
      return; // hidden right now
    }
    var over = body.scrollHeight > body.clientHeight + 2;
    box.classList.toggle("is-clamped", over);
    btn.hidden = !over;
  }

  function initClamp(box) {
    if (box.getAttribute("data-clamp-ready") !== "1") {
      box.setAttribute("data-clamp-ready", "1");
      var btn = box.querySelector(".clamp__btn");
      if (btn) {
        btn.addEventListener("click", function () {
          var open = box.classList.toggle("is-open");
          btn.textContent = open ? "See less" : "See more";
          btn.setAttribute("aria-expanded", open ? "true" : "false");
          measure(box);
        });
      }
    }
    measure(box);
  }

  function refreshClamps(root) {
    Array.prototype.forEach.call(
      (root || document).querySelectorAll("[data-clamp]"),
      initClamp,
    );
  }
  window.PortfolioClamp = { refresh: refreshClamps };

  refreshClamps();
  window.addEventListener("load", function () {
    refreshClamps();
  });
  if (document.fonts && document.fonts.ready) {
    document.fonts.ready.then(function () {
      refreshClamps();
    });
  }
  var resizeTimer = null;
  window.addEventListener("resize", function () {
    window.clearTimeout(resizeTimer);
    resizeTimer = window.setTimeout(function () {
      refreshClamps();
    }, 150);
  });

  /* ---------- 2. Show earlier roles ---------- */
  var rolesBtn = document.querySelector("[data-roles-more]");
  if (rolesBtn) {
    var extra = Array.prototype.slice.call(
      document.querySelectorAll("[data-more-role]"),
    );
    var rolesOpen = false;
    rolesBtn.addEventListener("click", function () {
      rolesOpen = !rolesOpen;
      extra.forEach(function (el) {
        el.hidden = !rolesOpen;
      });
      rolesBtn.setAttribute("aria-expanded", rolesOpen ? "true" : "false");
      rolesBtn.textContent = rolesOpen
        ? "Show fewer roles"
        : "Show " +
          extra.length +
          " earlier role" +
          (extra.length === 1 ? "" : "s");
      refreshClamps();
    });
  }

  /* ---------- Dialog helper (native <dialog>) ---------- */
  function makeDialog(extraClass) {
    if (typeof HTMLDialogElement !== "function") {
      return null;
    }
    var dlg = document.createElement("dialog");
    dlg.className = "pf-dialog " + extraClass;

    var close = document.createElement("button");
    close.type = "button";
    close.className = "pf-dialog__close icon-btn";
    close.setAttribute("aria-label", "Close");
    close.innerHTML = '<i class="bi bi-x-lg" aria-hidden="true"></i>';

    var inner = document.createElement("div");
    inner.className = "pf-dialog__inner";

    dlg.appendChild(close);
    dlg.appendChild(inner);
    document.body.appendChild(dlg);

    close.addEventListener("click", function () {
      dlg.close();
    });
    dlg.addEventListener("click", function (ev) {
      if (ev.target === dlg) {
        dlg.close();
      }
    });
    return { dlg: dlg, inner: inner };
  }

  /* ---------- 3. Achievements slider ---------- */
  var acar = document.querySelector("[data-acar]");
  if (acar) {
    (function (root) {
      var track = root.querySelector(".acar__track");
      var prev = root.querySelector("[data-acar-prev]");
      var next = root.querySelector("[data-acar-next]");
      var originals = Array.prototype.slice.call(track.children);
      var detail = makeDialog("ach-dialog");

      var SPEED = 40; // pixels per second
      var dialogOpen = false;
      var hovering = false;
      var holdUntil = 0;
      var dragMoved = false;
      var drag = null;
      var loop = 0;
      var pos = 0;
      var last = 0;

      function now() {
        return window.performance ? performance.now() : Date.now();
      }
      function hold() {
        holdUntil = now() + 3500;
      }

      function openCard(card) {
        var source = card.querySelector(".ach-detail");
        if (!source || !detail) {
          return;
        }
        detail.inner.innerHTML = source.innerHTML;
        dialogOpen = true;
        detail.dlg.showModal();
        detail.inner.scrollTop = 0;
      }
      if (detail) {
        detail.dlg.addEventListener("close", function () {
          dialogOpen = false;
          holdUntil = now() + 800;
        });
      }

      track.addEventListener("click", function (ev) {
        if (dragMoved) {
          dragMoved = false;
          return;
        }
        var card = ev.target.closest("[data-ach-open]");
        if (card && !ev.target.closest("a")) {
          openCard(card);
        }
      });
      track.addEventListener("keydown", function (ev) {
        if (ev.key !== "Enter" && ev.key !== " ") {
          return;
        }
        var card = ev.target.closest("[data-ach-open]");
        if (card) {
          ev.preventDefault();
          openCard(card);
        }
      });

      // Few cards: no scrolling needed, show them as a normal grid
      if (track.scrollWidth <= track.clientWidth + 4) {
        root.classList.add("is-static");
        return;
      }

      // Seamless loop: [copy][original][copy]; the scroll position stays inside the middle set
      var before = document.createDocumentFragment();
      var after = document.createDocumentFragment();
      originals.forEach(function (card) {
        [before, after].forEach(function (frag) {
          var clone = card.cloneNode(true);
          clone.setAttribute("aria-hidden", "true");
          clone.setAttribute("tabindex", "-1");
          frag.appendChild(clone);
        });
      });
      track.insertBefore(before, track.firstChild);
      track.appendChild(after);

      function measureLoop() {
        loop = originals[0].offsetLeft - track.children[0].offsetLeft;
      }
      measureLoop();
      track.scrollLeft = loop;
      pos = loop;

      function normalize() {
        var sl = track.scrollLeft;
        if (sl < loop * 0.5) {
          track.scrollLeft = sl + loop;
        } else if (sl >= loop * 1.5) {
          track.scrollLeft = sl - loop;
        }
      }
      track.addEventListener(
        "scroll",
        function () {
          if (Math.abs(track.scrollLeft - pos) > 3) {
            hold(); // the user is scrolling
          }
          normalize();
        },
        { passive: true },
      );

      [
        "touchstart",
        "touchend",
        "pointerdown",
        "pointerup",
        "wheel",
        "keydown",
        "focusin",
      ].forEach(function (type) {
        root.addEventListener(type, hold, { passive: true });
      });
      root.addEventListener("mouseenter", function () {
        hovering = true;
      });
      root.addEventListener("mouseleave", function () {
        hovering = false;
        holdUntil = now() + 600;
      });

      // Mouse drag
      track.addEventListener("pointerdown", function (ev) {
        if (ev.pointerType !== "mouse" || ev.button !== 0) {
          return;
        }
        drag = { x: ev.clientX, left: track.scrollLeft };
        dragMoved = false;
      });
      window.addEventListener("pointermove", function (ev) {
        if (!drag) {
          return;
        }
        var dx = ev.clientX - drag.x;
        if (Math.abs(dx) > 5) {
          dragMoved = true;
        }
        if (dragMoved) {
          track.scrollLeft = drag.left - dx;
        }
      });
      window.addEventListener("pointerup", function () {
        drag = null;
      });

      function step() {
        var card = track.querySelector(".acard");
        return card ? card.getBoundingClientRect().width + 16 : 280;
      }
      prev.addEventListener("click", function () {
        hold();
        track.scrollBy({ left: -step(), behavior: reduce ? "auto" : "smooth" });
      });
      next.addEventListener("click", function () {
        hold();
        track.scrollBy({ left: step(), behavior: reduce ? "auto" : "smooth" });
      });

      var rt = null;
      window.addEventListener("resize", function () {
        window.clearTimeout(rt);
        rt = window.setTimeout(measureLoop, 150);
      });

      function tick(t) {
        if (!last) {
          last = t;
        }
        var dt = Math.min(t - last, 64);
        last = t;

        if (hovering || dialogOpen || document.hidden || t < holdUntil) {
          pos = track.scrollLeft; // paused: follow wherever the user is
        } else {
          pos += (SPEED * dt) / 1000;
          if (pos >= loop * 1.5) {
            pos -= loop;
          }
          track.scrollLeft = pos;
        }
        window.requestAnimationFrame(tick);
      }
      if (!reduce) {
        window.requestAnimationFrame(tick);
      }
    })(acar);
  }

  /* ---------- 4. All feedback window ---------- */
  var revBtn = document.querySelector("[data-rev-all]");
  var revTpl = document.getElementById("revAllTpl");
  if (revBtn && revTpl) {
    var revDlg = makeDialog("rev-dialog");
    if (revDlg) {
      revBtn.addEventListener("click", function () {
        revDlg.inner.textContent = "";
        var title = document.createElement("h3");
        title.textContent = revBtn.getAttribute("data-title") || "All feedback";
        revDlg.inner.appendChild(title);
        revDlg.inner.appendChild(revTpl.content.cloneNode(true));
        revDlg.dlg.showModal();
        revDlg.inner.scrollTop = 0;
        refreshClamps(revDlg.inner);
      });
    }
  }
})();
