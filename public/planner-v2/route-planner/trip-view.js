"use strict";

const $ = (id) => document.getElementById(id);
const token = new URLSearchParams(location.hash.slice(1)).get("plan");
const fieldMode = !token;
const num = new Intl.NumberFormat("el-GR", {maximumFractionDigits: 1});

async function viewTrip() {
  let trip;
  try {
    trip = token ? await readTripLink(token) : cleanTrip(JSON.parse(localStorage.getItem(offlineTripKey)));
  } catch { /* Show the appropriate empty state below. */ }
  if (!trip) {
    const error = $("trip-error");
    error.hidden = false;
    error.textContent = fieldMode ? "Άνοιξε ένα πλάνο από τον σχεδιαστή με το κουμπί «Trail Mode · Offline»." : "Ο σύνδεσμος του πλάνου είναι ελλιπής ή δεν υποστηρίζεται.";
    return;
  }

  $("trip-title").textContent = trip.title;
  $("trip-subtitle").textContent = (fieldMode ? "Trail Mode · αποθηκευμένο ίχνος" : "Κοινόχρηστο πλάνο") +
    (trip.simplified ? " · απλοποιημένο ίχνος" : "");
  $("trip-content").hidden = false;
  $("trip-map").dataset.field = String(fieldMode);
  $("trip-prepare").hidden = fieldMode;
  $("trip-gps").hidden = !fieldMode;
  $("field-note").hidden = !fieldMode;
  const map = L.map("map", {scrollWheelZoom: false, maxZoom: 18});
  map.attributionControl.setPrefix(false);
  if (!fieldMode || navigator.onLine) L.tileLayer("https://tile.openstreetmap.org/{z}/{x}/{y}.png", {
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
  }).addTo(map);
  const all = L.featureGroup().addTo(map);
  const layers = [];
  const cards = [];
  trip.days.forEach((day, i) => {
    const layer = L.polyline(day.sections, {color: tripColors[i % tripColors.length], weight: 5}).addTo(all);
    const end = day.sections.at(-1).at(-1);
    L.circleMarker(end, {radius: 5, color: "white", weight: 2, fillColor: tripColors[i % tripColors.length], fillOpacity: 1})
      .bindTooltip("Ημέρα " + (i + 1)).addTo(all);
    if (day.stop) {
      const label = document.createElement("span");
      label.textContent = day.stop.name;
      L.circleMarker(day.stop.point, {radius: 6, color: "#285f91", fillOpacity: .45}).bindTooltip(label).addTo(all);
    }
    layers.push(layer);
    const card = document.createElement("li");
    const button = document.createElement("button");
    button.type = "button";
    button.textContent = (i + 1) + " · " + day.title;
    button.addEventListener("click", () => selectDay(i));
    layer.on("click", () => selectDay(i));
    const details = document.createElement("p");
    const minutes = Math.round(day.seconds / 60);
    details.textContent = num.format(day.meters / 1000) + " km · " +
      (minutes >= 60 ? Math.floor(minutes / 60) + " ώρ. " : "") + minutes % 60 + " λ.";
    card.append(button, details);
    if (day.stop) {
      const stop = document.createElement("p");
      stop.textContent = "Στάση · " + day.stop.name;
      card.append(stop);
    }
    if (day.night && day.night !== day.stop?.name) {
      const note = document.createElement("p");
      note.textContent = "Διανυκτέρευση · " + day.night;
      card.append(note);
    }
    $("trip-days").append(card);
    cards.push(card);
  });

  for (const waypoint of trip.waypoints ?? []) {
    const label = document.createElement("span");
    label.textContent = waypoint.name;
    L.circleMarker(waypoint.point, {radius: 6, color: "#285f91", fillOpacity: .45}).bindTooltip(label).addTo(all);
  }

  function selectDay(index) {
    cards.forEach((card, i) => { card.dataset.active = String(i === index); });
    layers.forEach((layer, i) => layer.setStyle({opacity: index === null || i === index ? 1 : .25}));
    map.fitBounds(index === null ? all.getBounds() : layers[index].getBounds(), {padding: [28, 28], maxZoom: 16});
  }

  $("trip-fit").addEventListener("click", () => selectDay(null));
  $("trip-gpx").addEventListener("click", () => downloadTrip(trip));
  const file = new File([tripGpx(trip)], "altaroam-ekdromi.gpx", {type: "application/gpx+xml"});
  $("trip-send").hidden = !navigator.canShare?.({files: [file]});
  $("trip-send").addEventListener("click", () => navigator.share({files: [file], title: trip.title}).catch(() => {}));
  $("trip-prepare").addEventListener("click", async () => {
    $("trip-prepare").disabled = true;
    try {
      await prepareOfflineTrip(trip);
      history.replaceState(null, "", "trip.html");
      location.reload();
    } catch {
      $("gps-status").textContent = "Η αποθήκευση offline δεν ολοκληρώθηκε. Μπορείς να κατεβάσεις το GPX.";
      $("trip-prepare").disabled = false;
    }
  });
  selectDay(null);

  let watch = null;
  let position;
  let marker;
  let accuracy;
  const sections = trip.days.flatMap((day) => day.sections);
  function showPosition({coords}) {
    position = [coords.latitude, coords.longitude];
    if (!marker) {
      marker = L.circleMarker(position, {radius: 7, color: "white", weight: 2, fillColor: "#176fc5", fillOpacity: 1}).addTo(map);
      accuracy = L.circle(position, {radius: coords.accuracy, color: "#176fc5", weight: 1, fillOpacity: .12}).addTo(map);
      map.setView(position, 16);
    } else {
      marker.setLatLng(position);
      accuracy.setLatLng(position).setRadius(coords.accuracy);
    }
    let nearest = Infinity;
    for (const path of sections) {
      for (let i = 1; i < path.length; i++) nearest = Math.min(nearest, pointSegmentMeters(position, path[i - 1], path[i]));
    }
    $("trip-locate").hidden = false;
    $("gps-status").textContent = "Απόσταση από το ίχνος περίπου " + Math.round(nearest) +
      " m · ακρίβεια GPS περίπου " + Math.round(coords.accuracy) + " m.";
  }
  $("trip-locate").addEventListener("click", () => { if (position) map.setView(position, 16); });
  $("trip-gps").addEventListener("click", () => {
    if (watch !== null) {
      navigator.geolocation.clearWatch(watch);
      watch = null;
      $("trip-gps").textContent = "Έναρξη GPS";
      $("gps-status").textContent = "Το GPS σταμάτησε. Η τελευταία θέση μένει στον χάρτη.";
      return;
    }
    if (!navigator.geolocation) {
      $("gps-status").textContent = "Το GPS δεν είναι διαθέσιμο σε αυτόν τον browser.";
      return;
    }
    $("gps-status").textContent = "Αναμονή θέσης GPS…";
    watch = navigator.geolocation.watchPosition(showPosition, (error) => {
      $("gps-status").textContent = error.code === 1 ? "Η πρόσβαση στη θέση δεν επιτράπηκε." : "Το GPS δεν έχει ακόμη διαθέσιμη θέση.";
      if (error.code === 1) {
        navigator.geolocation.clearWatch(watch);
        watch = null;
        $("trip-gps").textContent = "Έναρξη GPS";
      }
    }, {enableHighAccuracy: true, timeout: 15000, maximumAge: 5000});
    $("trip-gps").textContent = "Διακοπή GPS";
  });
  window.addEventListener("pagehide", () => { if (watch !== null) navigator.geolocation.clearWatch(watch); });
}
viewTrip();
