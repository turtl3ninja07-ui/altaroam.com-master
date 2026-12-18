"use strict";

function tripTools(root, getTrip, report, {transfer = true} = {}) {
  root.innerHTML = `
    <div class="trip-actions">
      <button class="button secondary" type="button" data-trip-share>Κοινή χρήση πλάνου</button>
      <button class="button primary" type="button" data-trip-offline>Trail Mode · Offline</button>
      ${transfer ? '<button class="button secondary" type="button" data-trip-transfer>Προσθήκη στα πλάνα μου</button>' : ''}
    </div>
    <div class="trip-link" hidden>
      <label><input type="checkbox" data-include-notes> Συμπερίληψη σημειώσεων διαμονής</label>
      <button class="button secondary" type="button" data-create-link>Δημιουργία συνδέσμου</button>
      <label data-link-result hidden>Σύνδεσμος προβολής<input type="url" readonly data-share-url></label>
      <p class="trip-note">Για να ανοίξει ο σύνδεσμος, χρειάζεται πρόσβαση στο Site.</p>
    </div>
    <a class="planner-switch" href="${tripPageUrl.href}" data-saved-trip hidden>Άνοιγμα αποθηκευμένου ίχνους offline</a>`;
  const field = (name) => root.querySelector("[data-" + name + "]");
  const share = field("trip-share");
  const offline = field("trip-offline");
  const transferButton = field("trip-transfer");
  transferButton?.addEventListener("click", () => {
    const trip = cleanTrip(getTrip());
    if (!trip) {
      report("Το πλάνο υπερβαίνει το όριο μεταφοράς. Μπορείς να το εισαγάγεις ως GPX.");
      return;
    }
    try {
      sessionStorage.setItem("altaroam-planner-transfer", JSON.stringify({id: crypto.randomUUID(), trip}));
      location.assign(new URL("../", tripPageUrl));
    } catch { report("Η μεταφορά απέτυχε. Μπορείς να χρησιμοποιήσεις το GPX."); }
  });
  const panel = root.querySelector(".trip-link");
  const checkbox = field("include-notes");
  const result = field("link-result");
  const url = field("share-url");
  const create = field("create-link");

  function refresh(available) {
    share.disabled = !available;
    offline.disabled = !available;
    if (transferButton) transferButton.disabled = !available;
    if (!available) panel.hidden = true;
    result.hidden = true;
    try {
      field("saved-trip").hidden = !localStorage.getItem(offlineTripKey);
    } catch { /* Offline storage may be disabled. */ }
  }

  share.addEventListener("click", () => { panel.hidden = !panel.hidden; });
  checkbox.addEventListener("change", () => { result.hidden = true; });
  create.addEventListener("click", async () => {
    const trip = getTrip();
    if (!trip) return;
    create.disabled = true;
    result.hidden = true;
    try {
      const link = await makeTripLink(trip, checkbox.checked);
      url.value = link.url;
      result.hidden = false;
      url.select();
      let copied = false;
      try {
        await navigator.clipboard.writeText(link.url);
        copied = true;
      } catch { /* The selected address can be copied manually. */ }
      report((copied ? "Ο σύνδεσμος αντιγράφηκε." : "Ο σύνδεσμος είναι έτοιμος.") +
        (link.simplified ? " Η κοινόχρηστη προβολή χρησιμοποιεί απλοποιημένο ίχνος." : ""));
    } catch {
      report("Ο σύνδεσμος δεν μπόρεσε να δημιουργηθεί. Μπορείς να μοιραστείς το GPX.");
    } finally {
      create.disabled = false;
    }
  });
  offline.addEventListener("click", async () => {
    const trip = getTrip();
    if (!trip) return;
    offline.disabled = true;
    try {
      await prepareOfflineTrip(trip);
      location.assign(tripPageUrl);
    } catch {
      report("Ο browser δεν αποθήκευσε το ίχνος για offline χρήση. Η λήψη GPX παραμένει διαθέσιμη.");
      offline.disabled = false;
    }
  });
  return {refresh};
}
