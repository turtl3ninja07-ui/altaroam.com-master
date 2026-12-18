"use strict";

const name = "altaroam-trip-shell-v1";
const files = [
  "trip.html", "style.css", "trip.css", "navigation.css", "vendor/leaflet.css", "vendor/leaflet.js",
  "custom-routing.js", "trip-data.js", "trip-view.js"
].map((file) => new URL(file, self.registration.scope).href);

self.addEventListener("install", (event) => {
  event.waitUntil(caches.open(name).then((cache) => cache.addAll(files)).then(() => self.skipWaiting()));
});
self.addEventListener("activate", (event) => { event.waitUntil(self.clients.claim()); });
self.addEventListener("fetch", (event) => {
  if (event.request.method !== "GET") return;
  const url = new URL(event.request.url);
  if (!files.includes(url.href)) return;
  event.respondWith(fetch(event.request).catch(async () => (await caches.match(event.request)) ?? Response.error()));
});
