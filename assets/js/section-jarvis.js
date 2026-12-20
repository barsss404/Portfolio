/* =====================================================================
   assets/js/section-jarvis.js: Jarvis launcher + panel
   The conversation lives only in this page's memory: reloading the page (or pressing the
   "new conversation" button) starts a fresh one. Replies are drawn with textContent only.
   ===================================================================== */
(function () {
  "use strict";

  var root = document.getElementById("jv");
  if (!root) {
    return;
  }

  function q(sel) {
    return root.querySelector(sel);
  }
  function el(tag, cls, text) {
    var node = document.createElement(tag);
    if (cls) {
      node.className = cls;
    }
    if (text != null) {
      node.textContent = text;
    }
    return node;
  }

  var api = root.getAttribute("data-api");
  var token = root.getAttribute("data-token");
  var launcher = q(".jv-launcher");
  var panel = q(".jv-panel");
  var log = q(".jv-body");
  var welcome = q(".jv-welcome");
  var suggest = q(".jv-suggest");
  var form = q(".jv-form");
  var input = q(".jv-input");
  var sendBtn = q(".jv-send");
  var counter = q(".jv-count");
  var btnNew = q("[data-jv-new]");
  var btnFull = q("[data-jv-full]");
  var btnClose = q("[data-jv-close]");
  var boot = q(".jv-boot");
  var teaser = q(".jv-teaser");
  var logoTpl = document.getElementById("jvLogoTpl");

  var reduce = !!(
    window.matchMedia &&
    window.matchMedia("(prefers-reduced-motion: reduce)").matches
  );
  var coarse = !!(
    window.matchMedia && window.matchMedia("(pointer: coarse)").matches
  );
  var MAX = parseInt(input.getAttribute("maxlength"), 10) || 500;

  var turns = []; // [{role: "u" | "j", content: "..."}]
  var busy = false;
  var isOpen = false;
  var booted = false;
  var gen = 0; // changes on reset so a late answer to an old conversation is ignored

  /* ---------- Small helpers ---------- */
  function toEnd() {
    window.requestAnimationFrame(function () {
      log.scrollTo({
        top: log.scrollHeight,
        behavior: reduce ? "auto" : "smooth",
      });
    });
  }

  function inline(node, text) {
    String(text)
      .split(/(\*\*[^*]+\*\*)/g)
      .forEach(function (part) {
        if (!part) {
          return;
        }
        if (
          part.length > 4 &&
          part.slice(0, 2) === "**" &&
          part.slice(-2) === "**"
        ) {
          node.appendChild(el("strong", null, part.slice(2, -2)));
        } else {
          node.appendChild(document.createTextNode(part));
        }
      });
  }

  function rich(container, text) {
    var list = null;
    String(text)
      .split(/\n/)
      .forEach(function (line) {
        var bullet = /^\s*[-•*]\s+(.*)$/.exec(line);
        if (bullet) {
          if (!list) {
            list = el("ul");
            container.appendChild(list);
          }
          var li = el("li");
          inline(li, bullet[1]);
          list.appendChild(li);
          return;
        }
        list = null;
        if (line.trim() === "") {
          return;
        }
        var p = el("p");
        inline(p, line);
        container.appendChild(p);
      });
  }

  function avatar() {
    var a = el("span", "jv-avatar");
    if (logoTpl) {
      a.appendChild(logoTpl.content.cloneNode(true));
    }
    return a;
  }

  function linkButton(l) {
    var a = el("a", "jv-link");
    a.href = l.url;
    var sameSection = false;
    var plain = false;
    try {
      var u = new URL(l.url, window.location.href);
      sameSection =
        u.hash !== "" &&
        u.origin === window.location.origin &&
        u.pathname === window.location.pathname;
      plain = u.protocol === "mailto:" || u.protocol === "tel:";
    } catch (e) {
      /* keep defaults */
    }
    if (sameSection) {
      a.addEventListener("click", function () {
        closePanel(false);
      });
    } else if (!plain) {
      a.target = "_blank";
      a.rel = "noopener noreferrer";
    }
    var icon = el("i");
    icon.className = l.icon || "bi bi-link-45deg";
    icon.setAttribute("aria-hidden", "true");
    a.appendChild(icon);
    a.appendChild(el("span", null, l.label));
    return a;
  }

  /* ---------- Messages ---------- */
  function addUser(text) {
    var row = el("div", "jv-msg jv-msg--u");
    var wrap = el("div", "jv-wrap");
    wrap.appendChild(el("div", "jv-bubble", text));
    row.appendChild(wrap);
    log.appendChild(row);
    toEnd();
  }

  function addJarvis(data, isError, retryText) {
    var row = el("div", "jv-msg jv-msg--j" + (isError ? " jv-msg--err" : ""));
    row.appendChild(avatar());
    var wrap = el("div", "jv-wrap");
    var bubble = el("div", "jv-bubble");
    rich(bubble, data.reply);
    wrap.appendChild(bubble);

    if (data.links && data.links.length) {
      var links = el("div", "jv-links");
      data.links.forEach(function (l) {
        links.appendChild(linkButton(l));
      });
      wrap.appendChild(links);
    }
    if (retryText) {
      var retry = el("button", "jv-chip jv-retry");
      retry.type = "button";
      retry.textContent = "Try again";
      retry.addEventListener("click", function () {
        row.remove();
        send(retryText, true);
      });
      wrap.appendChild(retry);
    }
    row.appendChild(wrap);
    log.appendChild(row);
    toEnd();
  }

  function addTyping() {
    var row = el("div", "jv-msg jv-msg--j jv-typing");
    row.appendChild(avatar());
    var wrap = el("div", "jv-wrap");
    var bubble = el("div", "jv-bubble");
    bubble.appendChild(el("i"));
    bubble.appendChild(el("i"));
    bubble.appendChild(el("i"));
    wrap.appendChild(bubble);
    row.appendChild(wrap);
    log.appendChild(row);
    toEnd();
    return row;
  }

  function setSuggestions(list) {
    suggest.textContent = "";
    (list || []).forEach(function (text) {
      var chip = el("button", "jv-chip", text);
      chip.type = "button";
      chip.addEventListener("click", function () {
        send(text);
      });
      suggest.appendChild(chip);
    });
    suggest.hidden = !(list && list.length);
  }

  /* ---------- Sending ---------- */
  function updateSend() {
    var len = input.value.trim().length;
    sendBtn.disabled = busy || len === 0;
    counter.textContent =
      input.value.length > MAX * 0.8 ? input.value.length + " / " + MAX : "";
  }

  function autosize() {
    input.style.height = "auto";
    input.style.height = Math.min(input.scrollHeight, 112) + "px";
  }

  function send(text, isRetry) {
    text = String(text || "").trim();
    if (!text || busy) {
      return;
    }
    welcome.hidden = true;
    setSuggestions([]);
    if (!isRetry) {
      addUser(text);
    }
    input.value = "";
    autosize();

    busy = true;
    updateSend();
    var typing = addTyping();
    var mine = gen;

    var history = turns.slice(-8).map(function (t) {
      return { role: t.role, content: t.content.slice(0, 600) };
    });

    fetch(api, {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
      },
      body: JSON.stringify({ token: token, message: text, history: history }),
    })
      .then(function (res) {
        return res
          .json()
          .catch(function () {
            return null;
          })
          .then(function (data) {
            return { data: data };
          });
      })
      .then(function (r) {
        if (mine !== gen) {
          return;
        }
        typing.remove();
        if (r.data && r.data.ok) {
          turns.push(
            { role: "u", content: text },
            { role: "j", content: r.data.reply },
          );
          addJarvis(r.data, false, null);
          setSuggestions(r.data.suggestions);
        } else {
          var message =
            (r.data && r.data.message) ||
            "Something went wrong. Please try again.";
          var expired = !!(r.data && r.data.expired);
          addJarvis({ reply: message, links: [] }, true, expired ? null : text);
        }
      })
      .catch(function () {
        if (mine !== gen) {
          return;
        }
        typing.remove();
        addJarvis(
          {
            reply:
              "I lost the connection for a moment. Please check your internet and try again.",
            links: [],
          },
          true,
          text,
        );
      })
      .then(function () {
        if (mine === gen) {
          busy = false;
          updateSend();
          if (isOpen && !coarse) {
            input.focus();
          }
        }
      });
  }

  /* ---------- Panel ---------- */
  function runBoot() {
    booted = true;
    if (!boot || reduce) {
      if (boot) {
        boot.hidden = true;
      }
      return;
    }
    boot.hidden = false;
    boot.classList.remove("is-done");
    window.setTimeout(function () {
      boot.classList.add("is-done");
      window.setTimeout(function () {
        boot.hidden = true;
      }, 450);
    }, 1100);
  }

  function hideTeaser() {
    if (teaser) {
      teaser.hidden = true;
    }
  }

  function openPanel() {
    if (isOpen) {
      return;
    }
    isOpen = true;
    hideTeaser();
    panel.hidden = false;
    root.classList.add("is-open");
    launcher.setAttribute("aria-expanded", "true");
    window.requestAnimationFrame(function () {
      panel.classList.add("is-in");
    });
    if (!booted) {
      runBoot();
    }
    if (!coarse) {
      window.setTimeout(function () {
        input.focus();
      }, 350);
    }
  }

  function setFull(on) {
    root.classList.toggle("is-full", on);
    document.body.classList.toggle("jv-lock", on);
    var icon = btnFull.querySelector("i");
    if (icon) {
      icon.className = on ? "bi bi-fullscreen-exit" : "bi bi-arrows-fullscreen";
    }
    var label = on ? "Small screen" : "Full screen";
    btnFull.setAttribute("aria-label", label);
    btnFull.title = label;
    toEnd();
  }

  function closePanel(returnFocus) {
    if (!isOpen) {
      return;
    }
    isOpen = false;
    panel.classList.remove("is-in");
    root.classList.remove("is-open");
    launcher.setAttribute("aria-expanded", "false");
    setFull(false);
    window.setTimeout(function () {
      if (!isOpen) {
        panel.hidden = true;
      }
    }, 260);
    if (returnFocus !== false) {
      launcher.focus();
    }
  }

  function reset() {
    gen++;
    turns = [];
    busy = false;
    Array.prototype.slice
      .call(log.querySelectorAll(".jv-msg"))
      .forEach(function (n) {
        n.remove();
      });
    setSuggestions([]);
    welcome.hidden = false;
    input.value = "";
    autosize();
    updateSend();
    log.scrollTop = 0;
  }

  /* ---------- Events ---------- */
  launcher.addEventListener("click", openPanel);
  btnClose.addEventListener("click", function () {
    closePanel(true);
  });
  btnFull.addEventListener("click", function () {
    setFull(!root.classList.contains("is-full"));
  });
  btnNew.addEventListener("click", reset);

  welcome.querySelectorAll("[data-q]").forEach(function (chip) {
    chip.addEventListener("click", function () {
      send(chip.getAttribute("data-q"));
    });
  });

  form.addEventListener("submit", function (ev) {
    ev.preventDefault();
    send(input.value);
  });
  input.addEventListener("input", function () {
    autosize();
    updateSend();
  });
  input.addEventListener("keydown", function (ev) {
    if (ev.key === "Enter" && !ev.shiftKey && !ev.isComposing) {
      ev.preventDefault();
      send(input.value);
    }
  });

  document.addEventListener("keydown", function (ev) {
    if (ev.key !== "Escape" || !isOpen) {
      return;
    }
    if (root.classList.contains("is-full")) {
      setFull(false);
    } else {
      closePanel(true);
    }
  });

  if (teaser) {
    teaser.addEventListener("click", function (ev) {
      if (ev.target.closest(".jv-teaser__x")) {
        hideTeaser();
      } else {
        openPanel();
      }
    });
    var seen = false;
    try {
      seen = window.sessionStorage.getItem("jv-teased") === "1";
    } catch (e) {
      seen = false;
    }
    if (!seen) {
      window.setTimeout(function () {
        if (isOpen) {
          return;
        }
        teaser.hidden = false;
        try {
          window.sessionStorage.setItem("jv-teased", "1");
        } catch (e) {
          /* storage blocked */
        }
        window.setTimeout(hideTeaser, 12000);
      }, 7000);
    }
  }

  updateSend();
})();
