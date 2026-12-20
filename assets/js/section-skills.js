/* =====================================================================
   assets/js/section-skills.js: category filter + "show all" for the skill tiles
   Without JavaScript every tile simply stays visible.
   ===================================================================== */
(function () {
  "use strict";

  var board = document.getElementById("skillsBoard");
  if (!board) {
    return;
  }

  var LIMIT = 12; // tiles shown before "Show all" (only in the All view)
  var tiles = Array.prototype.slice.call(board.querySelectorAll(".skill-tile"));
  var filters = Array.prototype.slice.call(
    document.querySelectorAll("[data-skill-filter]"),
  );
  var more = document.querySelector("[data-skills-more]");
  var state = { cat: "all", expanded: false };

  function apply(animate) {
    var matched = 0;
    var shown = 0;

    tiles.forEach(function (tile) {
      var match =
        state.cat === "all" || tile.getAttribute("data-cat") === state.cat;
      var visible = false;

      if (match) {
        matched++;
        visible = state.cat !== "all" || state.expanded || matched <= LIMIT;
      }

      tile.hidden = !visible;
      if (visible) {
        if (animate) {
          tile.style.setProperty("--n", String(shown));
          tile.classList.remove("is-entering");
          void tile.offsetWidth; // restart the animation
          tile.classList.add("is-entering");
        }
        shown++;
      }
    });

    filters.forEach(function (btn) {
      var on = btn.getAttribute("data-skill-filter") === state.cat;
      btn.classList.toggle("is-active", on);
      btn.setAttribute("aria-pressed", on ? "true" : "false");
    });

    if (more) {
      var needed = state.cat === "all" && tiles.length > LIMIT;
      more.hidden = !needed;
      more.setAttribute("aria-expanded", state.expanded ? "true" : "false");
      more.textContent = state.expanded
        ? "Show fewer"
        : "Show all " + tiles.length + " technologies";
    }
  }

  filters.forEach(function (btn) {
    btn.addEventListener("click", function () {
      state.cat = btn.getAttribute("data-skill-filter");
      state.expanded = false;
      apply(true);
    });
  });

  if (more) {
    more.addEventListener("click", function () {
      state.expanded = !state.expanded;
      apply(true);
    });
  }

  apply(false);
})();
