/* =====================================================================
   admin/sw.js: service worker of the admin app (scope: the admin/ folder)
   Shows push notifications and opens the right admin page when one is tapped.
   It deliberately caches nothing, so you never see stale admin pages.
   ===================================================================== */
self.addEventListener("install", function () {
  self.skipWaiting();
});

self.addEventListener("activate", function (event) {
  event.waitUntil(self.clients.claim());
});

self.addEventListener("push", function (event) {
  var data = {};
  try {
    data = event.data ? event.data.json() : {};
  } catch (e) {
    data = { body: event.data ? event.data.text() : "" };
  }

  var title = data.title || "Portfolio";
  event.waitUntil(
    self.registration.showNotification(title, {
      body: data.body || "",
      tag: data.tag || undefined,
      icon: data.icon || undefined,
      badge: data.icon || undefined,
      data: { url: data.url || self.registration.scope },
    }),
  );
});

self.addEventListener("notificationclick", function (event) {
  event.notification.close();
  var target =
    (event.notification.data && event.notification.data.url) ||
    self.registration.scope;

  event.waitUntil(
    self.clients
      .matchAll({ type: "window", includeUncontrolled: true })
      .then(function (list) {
        for (var i = 0; i < list.length; i++) {
          var client = list[i];
          if (
            client.url.indexOf(self.registration.scope) === 0 &&
            "focus" in client
          ) {
            if ("navigate" in client) {
              return client.navigate(target).then(function (c) {
                return c ? c.focus() : undefined;
              });
            }
            return client.focus();
          }
        }
        return self.clients.openWindow(target);
      }),
  );
});
