"use strict";

const tripPageUrl = new URL("trip.html", document.currentScript.src);
const offlineTripKey = "altaroam-offline-trip-v1";
const tripColors = ["#184d3c", "#a94e27", "#285f91", "#72518d", "#8b5a15", "#197381"];
const maxLinkLength = 18000;

function cleanTrip(value) {
  if (!value || typeof value.title !== "string" || !Array.isArray(value.days) || !value.days.length || value.days.length > 30) return null;
  if (value.waypoints !== undefined && (!Array.isArray(value.waypoints) || value.waypoints.length > 500 ||
      !value.waypoints.every(validTripPoint))) return null;
  let points = 0;
  for (const day of value.days) {
    if (!day || typeof day.title !== "string" || typeof day.night !== "string" ||
      !Number.isFinite(day.meters) || day.meters < 0 || !Number.isFinite(day.seconds) || day.seconds < 0 ||
      !Array.isArray(day.sections) || !day.sections.length || day.sections.length > 40) return null;
    if (day.stop && !validTripPoint(day.stop)) return null;
    for (const path of day.sections) {
      if (!Array.isArray(path) || path.length < 2) return null;
      points += path.length;
      if (points > 70000 || !path.every((p) => Array.isArray(p) && p.length === 2 &&
          p.every(Number.isFinite) && Math.abs(p[0]) <= 90 && Math.abs(p[1]) <= 180)) return null;
    }
  }
  return value;
}

function validTripPoint(value) {
  return Boolean(value && typeof value.name === "string" && Array.isArray(value.point) &&
    value.point.length === 2 && value.point.every(Number.isFinite) &&
    Math.abs(value.point[0]) <= 90 && Math.abs(value.point[1]) <= 180);
}

function packPath(path, stride) {
  let prev = [0, 0];
  return path.flatMap((point, index) => {
    if (index % stride && index !== path.length - 1) return [];
    const int = point.slice(0, 2).map((value) => Math.round(value * 1e5));
    const delta = [int[0] - prev[0], int[1] - prev[1]];
    prev = int;
    return delta;
  });
}

function unpackPath(coords) {
  if (!Array.isArray(coords) || coords.length < 4 || coords.length % 2 || !coords.every(Number.isSafeInteger)) throw new Error("Invalid track");
  const path = [];
  let lat = 0;
  let lon = 0;
  for (let i = 0; i < coords.length; i += 2) {
    lat += coords[i];
    lon += coords[i + 1];
    path.push([lat / 1e5, lon / 1e5]);
  }
  return path;
}

async function makeTripLink(trip, includeNotes) {
  for (const stride of [1, 2, 4, 8, 16, 32]) {
    const data = [1, trip.title, stride > 1, trip.days.map(({title, meters, seconds, night, sections, stop}) =>
      [title, Math.round(meters), Math.round(seconds), includeNotes ? night : "", sections.map((path) => packPath(path, stride)), stop]), trip.waypoints];
    const compressed = new Blob([JSON.stringify(data)]).stream().pipeThrough(new CompressionStream("gzip"));
    const bytes = new Uint8Array(await new Response(compressed).arrayBuffer());
    if (bytes.length > maxLinkLength * .74) continue;
    const token = btoa(String.fromCharCode(...bytes)).replaceAll("+", "-").replaceAll("/", "_").replace(/=+$/, "");
    const url = new URL(tripPageUrl);
    url.hash = "plan=" + token;
    if (url.href.length <= maxLinkLength) return {url: url.href, simplified: stride > 1};
  }
  throw new Error("Plan too large");
}

async function readTripLink(token) {
  if (!/^[\w-]+$/.test(token) || token.length > maxLinkLength) throw new Error("Invalid link");
  const bytes = Uint8Array.from(atob(token.replaceAll("-", "+").replaceAll("_", "/")), (char) => char.charCodeAt(0));
  const reader = new Blob([bytes]).stream().pipeThrough(new DecompressionStream("gzip")).getReader();
  const chunks = [];
  let length = 0;
  while (true) {
    const {value, done} = await reader.read();
    if (done) break;
    length += value.length;
    if (length > 2_500_000) {
      await reader.cancel();
      throw new Error("Plan too large");
    }
    chunks.push(value);
  }
  const [version, title, simplified, days, waypoints] = JSON.parse(await new Blob(chunks).text());
  if (version !== 1 || !Array.isArray(days) || days.length > 30) throw new Error("Invalid version");
  return cleanTrip({title, simplified: simplified === true, waypoints: waypoints ?? undefined, days: days.map(([name, meters, seconds, night, sections, stop]) =>
    ({title: name, meters, seconds, night, sections: sections.map(unpackPath), stop}))});
}

function tripGpx(trip) {
  const clean = (text) => text.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;");
  const waypoints = [...(trip.waypoints ?? []), ...trip.days.flatMap(day => day.stop ? [day.stop] : [])]
    .map(({name, point: [lat, lon]}) => '<wpt lat="' + lat + '" lon="' + lon + '"><name>' + clean(name) + '</name></wpt>').join("");
  const tracks = trip.days.map(({title, sections}) => "<trk><name>" + clean(title) + "</name>" +
    sections.map((path) => "<trkseg>" + path.map(([lat, lon]) => '<trkpt lat="' + lat + '" lon="' + lon + '"/>').join("") +
      "</trkseg>").join("") + "</trk>").join("");
  return '<?xml version="1.0" encoding="UTF-8"?><gpx version="1.1" creator="AltaRoam Planner Demo" xmlns="http://www.topografix.com/GPX/1/1">' +
    "<metadata><name>" + clean(trip.title) + "</name></metadata>" + waypoints + tracks + "</gpx>";
}

async function prepareOfflineTrip(trip) {
  if (!("serviceWorker" in navigator)) throw new Error("Offline storage unsupported");
  const registration = await navigator.serviceWorker.register(new URL("trip-sw.js", tripPageUrl));
  const worker = registration.active ?? registration.waiting ?? registration.installing;
  if (!worker) throw new Error("Offline worker unavailable");
  if (worker.state !== "activated") {
    await new Promise((resolve, reject) => {
      const finish = (error) => {
        worker.removeEventListener("statechange", inspect);
        clearTimeout(timer);
        if (error) reject(error);
        else resolve();
      };
      const inspect = () => {
        if (worker.state === "activated") finish();
        if (worker.state === "redundant") finish(new Error("Offline worker failed"));
      };
      const timer = setTimeout(() => finish(new Error("Offline storage timed out")), 12000);
      worker.addEventListener("statechange", inspect);
      inspect();
    });
  }
  const cache = await caches.open("altaroam-trip-shell-v1");
  if (!await cache.match(tripPageUrl.href)) throw new Error("Offline shell unavailable");
  localStorage.setItem(offlineTripKey, JSON.stringify(trip));
}

function downloadTrip(trip) {
  const url = URL.createObjectURL(new Blob([tripGpx(trip)], {type: "application/gpx+xml"}));
  const link = document.createElement("a");
  link.href = url;
  link.download = "altaroam-ekdromi.gpx";
  link.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}
