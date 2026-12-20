/* =====================================================================
   assets/js/section-projects.js: instant project filtering (type chips + 2 selects)
   Supports deep links like  /?tech=php#projects  and  /?type=web-application#projects
   ===================================================================== */
(function () {
  "use strict";

  var grid = document.getElementById("projGrid");
  if (!grid) {
    return;
  }

  var cards = Array.prototype.slice.call(
    grid.querySelectorAll("[data-project]"),
  );
  var chips = Array.prototype.slice.call(
    document.querySelectorAll("[data-proj-type]"),
  );
  var selOrigin = document.getElementById("projOrigin");
  var selTech = document.getElementById("projTech");
  var countEl = document.getElementById("projCount");
  var emptyEl = document.getElementById("projEmpty");
  var resetBtn = document.getElementById("projReset");

  var LIMIT = 6; // projects shown before "View all"
  var state = { type: "all", origin: "all", tech: "all", expanded: false };
  var moreBtn = document.getElementById("projMore");

  function hasOption(select, value) {
    if (!select) {
      return false;
    }
    return Array.prototype.some.call(select.options, function (o) {
      return o.value === value;
    });
  }

  function apply() {
    var shown = 0;
    var matched = 0;

    cards.forEach(function (card) {
      var okType =
        state.type === "all" || card.getAttribute("data-type") === state.type;
      var okOrigin =
        state.origin === "all" ||
        card.getAttribute("data-origin") === state.origin;
      var techs = " " + (card.getAttribute("data-tech") || "") + " ";
      var okTech =
        state.tech === "all" || techs.indexOf(" " + state.tech + " ") !== -1;
      var ok = okType && okOrigin && okTech;

      var visible = ok && (state.expanded || matched < LIMIT);
      if (ok) {
        matched++;
      }
      var wasHidden = card.hidden;
      card.hidden = !visible;
      if (visible) {
        if (wasHidden) {
          card.style.setProperty("--n", String(shown % 6));
          card.classList.remove("is-entering");
          void card.offsetWidth; // restart the entrance animation
          card.classList.add("is-entering");
        }
        shown++;
      }
    });

    if (moreBtn) {
      moreBtn.hidden = matched <= LIMIT;
      moreBtn.setAttribute("aria-expanded", state.expanded ? "true" : "false");
      moreBtn.textContent = state.expanded
        ? "Show fewer projects"
        : "View all " + matched + " projects";
    }

    chips.forEach(function (chip) {
      var on = chip.getAttribute("data-proj-type") === state.type;
      chip.classList.toggle("is-active", on);
      chip.setAttribute("aria-pressed", on ? "true" : "false");
    });
    if (selOrigin) {
      selOrigin.value = state.origin;
    }
    if (selTech) {
      selTech.value = state.tech;
    }

    if (countEl) {
      countEl.textContent =
        shown === cards.length
          ? cards.length + (cards.length === 1 ? " project" : " projects")
          : "Showing " + shown + " of " + cards.length + " projects";
    }
    if (emptyEl) {
      emptyEl.hidden = shown !== 0;
    }
    grid.hidden = shown === 0;
  }

  chips.forEach(function (chip) {
    chip.addEventListener("click", function () {
      state.type = chip.getAttribute("data-proj-type");
      apply();
    });
  });
  if (selOrigin) {
    selOrigin.addEventListener("change", function () {
      state.origin = selOrigin.value;
      apply();
    });
  }
  if (selTech) {
    selTech.addEventListener("change", function () {
      state.tech = selTech.value;
      apply();
    });
  }
  if (resetBtn) {
    resetBtn.addEventListener("click", function () {
      state.type = state.origin = state.tech = "all";
      apply();
    });
  }

  // Deep links from the case-study page (only values that really exist are accepted)
  try {
    var params = new URLSearchParams(window.location.search);
    var t = params.get("type");
    var o = params.get("origin");
    var k = params.get("tech");
    if (
      t &&
      chips.some(function (c) {
        return c.getAttribute("data-proj-type") === t;
      })
    ) {
      state.type = t;
    }
    if (o && hasOption(selOrigin, o)) {
      state.origin = o;
    }
    if (k && hasOption(selTech, k)) {
      state.tech = k;
    }
  } catch (e) {
    /* old browser: ignore */
  }

  if (moreBtn) {
    moreBtn.addEventListener("click", function () {
      state.expanded = !state.expanded;
      apply();
    });
  }

  apply();
})();
