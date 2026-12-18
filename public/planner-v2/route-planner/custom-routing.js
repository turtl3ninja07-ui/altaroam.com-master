"use strict";

const greekBounds = [[34.7, 19.2], [41.8, 29.8]];
const maxRoutePoints = 15;

function walkingUrl(points) {
  const coordinates = points.map(({lat, lon}) => lon.toFixed(6) + "," + lat.toFixed(6)).join(";");
  const url = new URL("https://routing.openstreetmap.de/routed-foot/route/v1/driving/" + coordinates);
  url.search = new URLSearchParams({
    overview: "full", geometries: "geojson", steps: "true",
    radiuses: points.map(() => "80").join(";")
  });
  return url;
}

function readWalkingRoute(data, count) {
  const result = data.routes?.[0];
  if (data.code !== "Ok" || result?.legs?.length !== count - 1 || data.waypoints?.length !== count) return null;
  let ferry = false;
  const legs = result.legs.map((leg) => {
    const path = [];
    for (const step of leg.steps) {
      if (step.mode === "ferry" || step.intersections?.some((part) => part.classes?.includes("ferry"))) ferry = true;
      for (const [lon, lat] of step.geometry.coordinates) {
        const previous = path.at(-1);
        if (!previous || previous[0] !== lat || previous[1] !== lon) path.push([lat, lon]);
      }
    }
    return {path, meters: leg.distance, seconds: leg.duration};
  });
  if (ferry) return {ferry};
  if (legs.some((leg) => leg.path.length < 2)) return null;
  return {legs, snapped: data.waypoints.map(({location}) => [location[1], location[0]])};
}

function routeDays(points, legs) {
  const days = [];
  let start = 0;
  for (let index = 1; index < points.length; index++) {
    if (!points[index].endDay && index !== points.length - 1) continue;
    const sections = legs.slice(start, index);
    days.push({
      start, end: index, sections,
      meters: sections.reduce((sum, section) => sum + section.meters, 0),
      seconds: sections.reduce((sum, section) => sum + section.seconds, 0)
    });
    start = index;
  }
  return days;
}

function metersBetween(a, b) {
  const rad = Math.PI / 180;
  const h = Math.sin((b[0] - a[0]) * rad / 2) ** 2 +
    Math.cos(a[0] * rad) * Math.cos(b[0] * rad) * Math.sin((b[1] - a[1]) * rad / 2) ** 2;
  return 12742000 * Math.asin(Math.sqrt(h));
}

function sampleTrack(path, limit = 90) {
  let total = 0;
  const offsets = path.map((point, index) => {
    if (index) total += metersBetween(path[index - 1], point);
    return total;
  });
  const count = Math.max(2, Math.min(limit, Math.ceil(total / 90) + 1));
  let index = 1;
  return Array.from({length: count}, (_, i) => {
    const distance = i * total / (count - 1);
    while (index < path.length - 1 && offsets[index] < distance) index++;
    const span = offsets[index] - offsets[index - 1];
    const share = span ? (distance - offsets[index - 1]) / span : 0;
    const [lat, lon] = path[index - 1];
    const next = path[index];
    return {lat: lat + (next[0] - lat) * share, lon: lon + (next[1] - lon) * share, distance};
  });
}

function customGpx(days, offset = 0) {
  const tracks = days.map((day, index) => {
    const segments = day.sections.map(({path}) => "<trkseg>" +
      path.map(([lat, lon]) => '<trkpt lat="' + lat + '" lon="' + lon + '"/>').join("") + "</trkseg>").join("");
    return "<trk><name>AltaRoam · Ημέρα " + (offset + index + 1) + "</name>" + segments + "</trk>";
  }).join("");
  return '<?xml version="1.0" encoding="UTF-8"?><gpx version="1.1" creator="AltaRoam Planner Demo" xmlns="http://www.topografix.com/GPX/1/1">' +
    "<metadata><name>Εκδρομή AltaRoam</name></metadata>" + tracks + "</gpx>";
}

function pointSegmentMeters(point, start, end) {
  const lonScale = 111195 * Math.cos(point[0] * Math.PI / 180);
  const ax = (start[1] - point[1]) * lonScale;
  const ay = (start[0] - point[0]) * 111195;
  const bx = (end[1] - point[1]) * lonScale;
  const by = (end[0] - point[0]) * 111195;
  const dx = bx - ax;
  const dy = by - ay;
  const t = Math.max(0, Math.min(1, -(ax * dx + ay * dy) / (dx * dx + dy * dy || 1)));
  return Math.hypot(ax + t * dx, ay + t * dy);
}
