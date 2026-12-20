/* =====================================================================
   assets/js/admin-dashboard.js: draws the dashboard charts with Chart.js.
   Data comes from <script type="application/json" id="dashData">.
   Colors are read from the active theme and redraw when the theme changes.
   ===================================================================== */
(function () {
  "use strict";

  var node = document.getElementById("dashData");
  if (!node || typeof window.Chart === "undefined") {
    return;
  }

  var data;
  try {
    data = JSON.parse(node.textContent);
  } catch (e) {
    return;
  }

  var reduce = !!(
    window.matchMedia &&
    window.matchMedia("(prefers-reduced-motion: reduce)").matches
  );
  var charts = [];

  function css(name) {
    return getComputedStyle(document.documentElement)
      .getPropertyValue(name)
      .trim();
  }

  function palette() {
    return {
      accent: css("--accent"),
      accent2: css("--accent-2"),
      muted: css("--muted"),
      grid: css("--border"),
      surface: css("--surface"),
      font: css("--font-body") || "sans-serif",
    };
  }

  function canvas(name) {
    return document.querySelector('canvas[data-chart="' + name + '"]');
  }

  function build() {
    charts.forEach(function (c) {
      c.destroy();
    });
    charts = [];

    var c = palette();
    Chart.defaults.color = c.muted;
    Chart.defaults.font.family = c.font;
    Chart.defaults.animation = reduce ? false : { duration: 700 };

    var common = { responsive: true, maintainAspectRatio: false };

    var rating = canvas("rating");
    if (rating) {
      charts.push(
        new Chart(rating, {
          type: "bar",
          data: {
            labels: ["5 ★", "4 ★", "3 ★", "2 ★", "1 ★"],
            datasets: [
              {
                data: data.rating,
                backgroundColor: c.accent,
                borderRadius: 6,
                maxBarThickness: 22,
              },
            ],
          },
          options: Object.assign({}, common, {
            indexAxis: "y",
            plugins: { legend: { display: false } },
            scales: {
              x: {
                beginAtZero: true,
                ticks: { precision: 0 },
                grid: { color: c.grid },
              },
              y: { grid: { display: false } },
            },
          }),
        }),
      );
    }

    var months = canvas("months");
    if (months) {
      charts.push(
        new Chart(months, {
          type: "bar",
          data: {
            labels: data.months.labels,
            datasets: [
              {
                data: data.months.values,
                backgroundColor: c.accent,
                borderRadius: 6,
                maxBarThickness: 32,
              },
            ],
          },
          options: Object.assign({}, common, {
            plugins: { legend: { display: false } },
            scales: {
              y: {
                beginAtZero: true,
                ticks: { precision: 0 },
                grid: { color: c.grid },
              },
              x: { grid: { display: false } },
            },
          }),
        }),
      );
    }

    var projects = canvas("projects");
    if (projects) {
      charts.push(
        new Chart(projects, {
          type: "doughnut",
          data: {
            labels: data.projects.labels.map(function (label, i) {
              return label + " (" + data.projects.values[i] + ")";
            }),
            datasets: [
              {
                data: data.projects.values,
                backgroundColor: [c.accent, c.accent2, c.muted],
                borderColor: c.surface,
                borderWidth: 3,
              },
            ],
          },
          options: Object.assign({}, common, {
            cutout: "62%",
            plugins: {
              legend: {
                position: "bottom",
                labels: { boxWidth: 12, padding: 14 },
              },
            },
          }),
        }),
      );
    }
  }

  build();
  document.addEventListener("themechange", build);
})();
