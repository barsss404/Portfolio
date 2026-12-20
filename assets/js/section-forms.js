/* =====================================================================
   assets/js/section-forms.js: contact + review forms (validation, star rating,
   character counters, AJAX submit) and "show more reviews".
   The server (Batch 10) answers JSON: { ok: true|false, message: "...", errors: { field: "..." } }
   ===================================================================== */
(function () {
  "use strict";

  var reduce = !!(
    window.matchMedia &&
    window.matchMedia("(prefers-reduced-motion: reduce)").matches
  );

  /* ---------- Reviews: show more ---------- */
  var moreBtn = document.querySelector("[data-show-more]");
  if (moreBtn) {
    moreBtn.addEventListener("click", function () {
      document.querySelectorAll("[data-more-item]").forEach(function (el) {
        el.hidden = false;
      });
      moreBtn.hidden = true;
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
    if (field.form) {
      field.form.addEventListener("reset", function () {
        window.setTimeout(update, 0);
      });
    }
    update();
  });

  /* ---------- Forms ---------- */
  var EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

  function errorEl(node) {
    var id =
      node.getAttribute("data-error-id") || (node.id ? node.id + "-error" : "");
    return id ? document.getElementById(id) : null;
  }

  function showError(node, message) {
    var el = errorEl(node);
    if (el) {
      el.textContent = message || "";
    }
    if (node.tagName !== "FIELDSET") {
      node.setAttribute("aria-invalid", message ? "true" : "false");
    }
  }

  function checkField(field) {
    var value = field.value.trim();
    if (field.required && value === "") {
      return "This field is required.";
    }
    if (value === "") {
      return "";
    }
    if (field.minLength > 0 && value.length < field.minLength) {
      return "Please enter at least " + field.minLength + " characters.";
    }
    if (field.type === "email" && !EMAIL.test(value)) {
      return "Enter a valid email address.";
    }
    return "";
  }

  function setStatus(form, type, text, fallbackEmail) {
    var box = form.querySelector(".form-status");
    if (!box) {
      return;
    }
    box.className = "form-status" + (type ? " is-" + type : "");
    box.textContent = text || "";

    if (fallbackEmail) {
      box.appendChild(document.createTextNode(" "));
      var link = document.createElement("a");
      link.href = "mailto:" + fallbackEmail;
      link.textContent = fallbackEmail;
      box.appendChild(link);
      box.appendChild(document.createTextNode("."));
    }
    if (type) {
      box.scrollIntoView({
        block: "nearest",
        behavior: reduce ? "auto" : "smooth",
      });
    }
  }

  function setBusy(form, busy) {
    var btn = form.querySelector('[type="submit"]');
    if (!btn) {
      return;
    }
    var label = btn.querySelector("[data-label]");
    if (busy) {
      btn.setAttribute("data-original", label ? label.textContent : "");
      if (label) {
        label.textContent = "Sending…";
      }
    } else if (label && btn.hasAttribute("data-original")) {
      label.textContent = btn.getAttribute("data-original");
    }
    btn.disabled = busy;
    form.setAttribute("aria-busy", busy ? "true" : "false");
  }

  function applyServerErrors(form, errors) {
    var first = null;
    Object.keys(errors || {}).forEach(function (name) {
      var node =
        name === "rating"
          ? form.querySelector("[data-rating-group]")
          : form.elements[name];
      if (!node || (node.length !== undefined && node.tagName === undefined)) {
        return;
      }
      showError(node, String(errors[name]));
      if (!first) {
        first = node;
      }
    });
    if (first && first.focus && first.tagName !== "FIELDSET") {
      first.focus();
    }
  }

  // Centered "Are you sure?" window; calls proceed() only if the visitor confirms
  function askConfirm(form, proceed) {
    var title = "Submit your review?";
    var text =
      "Please check your rating and feedback. After you submit, it is sent for approval and cannot be edited.";

    if (typeof HTMLDialogElement !== "function") {
      if (window.confirm(title + " " + text)) {
        proceed();
      }
      return;
    }

    var chosen = form.querySelector('input[name="rating"]:checked');
    var dlg = document.createElement("dialog");
    dlg.className = "pf-dialog confirm-dialog";

    var inner = document.createElement("div");
    inner.className = "pf-dialog__inner";

    var icon = document.createElement("span");
    icon.className = "confirm-dialog__icon";
    icon.innerHTML = '<i class="bi bi-question-lg" aria-hidden="true"></i>';

    var h = document.createElement("h3");
    h.textContent = title;
    var p = document.createElement("p");
    p.textContent = text;
    var r = document.createElement("p");
    r.textContent = chosen ? "Your rating: " + chosen.value + " / 5" : "";

    var buttons = document.createElement("div");
    buttons.className = "confirm-dialog__buttons";
    var cancel = document.createElement("button");
    cancel.type = "button";
    cancel.className = "btn-pf btn-pf-outline";
    cancel.textContent = "Cancel";
    var yes = document.createElement("button");
    yes.type = "button";
    yes.className = "btn-pf btn-pf-primary";
    yes.textContent = "Yes, submit";
    buttons.appendChild(cancel);
    buttons.appendChild(yes);

    inner.appendChild(icon);
    inner.appendChild(h);
    inner.appendChild(p);
    if (chosen) {
      inner.appendChild(r);
    }
    inner.appendChild(buttons);
    dlg.appendChild(inner);
    document.body.appendChild(dlg);

    dlg.addEventListener("close", function () {
      dlg.remove();
    });
    cancel.addEventListener("click", function () {
      dlg.close();
    });
    yes.addEventListener("click", function () {
      dlg.close();
      proceed();
    });
    dlg.showModal();
    yes.focus();
  }

  function initForm(form) {
    var fallbackEmail = form.getAttribute("data-fallback-email") || "";
    var textFields = Array.prototype.slice.call(
      form.querySelectorAll(
        'input[required]:not([type="radio"]), textarea[required], select[required]',
      ),
    );
    var ratingGroup = form.querySelector("[data-rating-group]");
    var busy = false;

    textFields.forEach(function (field) {
      field.addEventListener("blur", function () {
        showError(field, checkField(field));
      });
      field.addEventListener("input", function () {
        if (field.getAttribute("aria-invalid") === "true") {
          showError(field, checkField(field));
        }
      });
    });

    if (ratingGroup) {
      ratingGroup.addEventListener("change", function () {
        showError(ratingGroup, "");
      });
    }

    form.addEventListener("submit", function (ev) {
      ev.preventDefault();
      if (busy) {
        return;
      }
      setStatus(form, "", "");

      var firstBad = null;
      textFields.forEach(function (field) {
        var message = checkField(field);
        showError(field, message);
        if (message && !firstBad) {
          firstBad = field;
        }
      });

      if (ratingGroup) {
        var chosen = form.querySelector('input[name="rating"]:checked');
        showError(ratingGroup, chosen ? "" : "Please choose a star rating.");
        if (!chosen && !firstBad) {
          firstBad = form.querySelector('input[name="rating"]');
        }
      }

      if (firstBad) {
        firstBad.focus();
        setStatus(
          form,
          "error",
          "Please fix the highlighted fields and try again.",
        );
        return;
      }

      var proceed = function () {
        busy = true;
        setBusy(form, true);

        fetch(form.action, {
          method: "POST",
          body: new FormData(form),
          headers: { Accept: "application/json", "X-Requested-With": "fetch" },
          credentials: "same-origin",
        })
          .then(function (res) {
            return res.text().then(function (text) {
              var data = null;
              try {
                data = JSON.parse(text);
              } catch (e) {
                data = null;
              }
              return data;
            });
          })
          .then(function (data) {
            if (
              data &&
              typeof data === "object" &&
              typeof data.ok === "boolean"
            ) {
              if (data.ok) {
                form.reset();
                textFields.forEach(function (field) {
                  showError(field, "");
                });
                if (ratingGroup) {
                  showError(ratingGroup, "");
                }
                setStatus(
                  form,
                  "success",
                  data.message || "Thank you! Your submission was received.",
                );
              } else {
                applyServerErrors(form, data.errors);
                setStatus(
                  form,
                  "error",
                  data.message ||
                    "Something went wrong. Please check the form and try again.",
                );
              }
            } else {
              // Not a JSON answer (endpoint missing or server error)
              setStatus(
                form,
                "error",
                "Sorry, this form can’t be submitted right now. Please email me directly at",
                fallbackEmail,
              );
            }
          })
          .catch(function () {
            setStatus(
              form,
              "error",
              "Network problem, so your message wasn’t sent. Please try again, or email me at",
              fallbackEmail,
            );
          })
          .then(function () {
            busy = false;
            setBusy(form, false);
          });
      };

      if (form.hasAttribute("data-confirm-submit")) {
        askConfirm(form, proceed);
      } else {
        proceed();
      }
    });
  }

  document.querySelectorAll("form[data-ajax-form]").forEach(initForm);
})();
