/* =====================================================================
   assets/js/admin-push.js: enable / disable phone notifications on THIS device
   Registers admin/sw.js, asks permission, subscribes and tells the server.
   ===================================================================== */
(function () {
  "use strict";

  var box = document.getElementById("pushBox");
  if (!box) {
    return;
  }

  var status = document.getElementById("pushStatus");
  var hint = document.getElementById("pushHint");
  var onBtn = document.getElementById("pushOn");
  var offBtn = document.getElementById("pushOff");
  var key = box.getAttribute("data-key");
  var swUrl = box.getAttribute("data-sw");
  var scope = box.getAttribute("data-scope");
  var api = box.getAttribute("data-api");
  var csrf = box.getAttribute("data-csrf");

  function say(text) {
    status.textContent = text;
  }
  function showHint(text) {
    hint.textContent = text;
    hint.hidden = !text;
  }
  function show(el, on) {
    el.hidden = !on;
  }

  function keyToBytes(base64) {
    var pad = "=".repeat((4 - (base64.length % 4)) % 4);
    var raw = atob((base64 + pad).replace(/-/g, "+").replace(/_/g, "/"));
    var out = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) {
      out[i] = raw.charCodeAt(i);
    }
    return out;
  }

  function post(payload) {
    return fetch(api, {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        "X-CSRF-Token": csrf,
      },
      body: JSON.stringify(payload),
    }).then(function (res) {
      return res.json().catch(function () {
        return { ok: false, message: "The server sent an unexpected answer." };
      });
    });
  }

  var isIos = /iphone|ipad|ipod/i.test(navigator.userAgent);
  var standalone =
    window.matchMedia("(display-mode: standalone)").matches ||
    window.navigator.standalone === true;

  if (
    !("serviceWorker" in navigator) ||
    !("PushManager" in window) ||
    !("Notification" in window)
  ) {
    say("This browser cannot receive push notifications.");
    if (isIos && !standalone) {
      showHint(
        "On iPhone: tap Share → Add to Home Screen, then open the app from your Home Screen and come back here.",
      );
    }
    return;
  }
  if (!window.isSecureContext) {
    say(
      "Push needs HTTPS (or localhost). Open the site over HTTPS to enable it.",
    );
    return;
  }

  function currentSubscription() {
    return navigator.serviceWorker.getRegistration(scope).then(function (reg) {
      return reg ? reg.pushManager.getSubscription() : null;
    });
  }

  function refresh() {
    if (Notification.permission === "denied") {
      say("Notifications are blocked for this site in your browser settings.");
      showHint(
        "Allow notifications for this site in the browser's site settings, then reload.",
      );
      show(onBtn, false);
      show(offBtn, false);
      return Promise.resolve();
    }
    return currentSubscription().then(function (sub) {
      if (sub) {
        say("This device is receiving notifications.");
        show(onBtn, false);
        show(offBtn, true);
      } else {
        say("This device is not receiving notifications yet.");
        show(onBtn, true);
        show(offBtn, false);
        if (isIos && !standalone) {
          showHint(
            "On iPhone, notifications only work from the Home Screen app: tap Share → Add to Home Screen, then open it from there.",
          );
        }
      }
    });
  }

  onBtn.addEventListener("click", function () {
    onBtn.disabled = true;
    say("Setting up…");

    Notification.requestPermission()
      .then(function (permission) {
        if (permission !== "granted") {
          throw new Error("Permission was not granted.");
        }
        return navigator.serviceWorker.register(swUrl, { scope: scope });
      })
      .then(function () {
        return navigator.serviceWorker.ready;
      })
      .then(function (reg) {
        return reg.pushManager.getSubscription().then(function (existing) {
          return existing
            ? existing.unsubscribe().then(function () {
                return reg;
              })
            : reg;
        });
      })
      .then(function (reg) {
        return reg.pushManager.subscribe({
          userVisibleOnly: true,
          applicationServerKey: keyToBytes(key),
        });
      })
      .then(function (sub) {
        var json = sub.toJSON();
        return post({
          action: "subscribe",
          endpoint: json.endpoint,
          keys: json.keys,
        });
      })
      .then(function (result) {
        if (!result.ok) {
          throw new Error(result.message);
        }
        showHint(
          "Done. Press “Send a test” to check it. Reload the page to see this device in the list.",
        );
      })
      .catch(function (err) {
        showHint(err && err.message ? err.message : "Something went wrong.");
      })
      .then(function () {
        onBtn.disabled = false;
        return refresh();
      });
  });

  offBtn.addEventListener("click", function () {
    offBtn.disabled = true;
    currentSubscription()
      .then(function (sub) {
        if (!sub) {
          return null;
        }
        var endpoint = sub.endpoint;
        return sub.unsubscribe().then(function () {
          return post({ action: "unsubscribe", endpoint: endpoint });
        });
      })
      .catch(function () {
        showHint("Could not remove this device. Try again.");
      })
      .then(function () {
        offBtn.disabled = false;
        return refresh();
      });
  });

  refresh();
})();
