# Official trail data sources (Greece)

A working list of Greek trail networks whose maintainers we should approach
for GPX data, what to ask for, and how to import what they send.

Links are only given where we already use them on the site (they come from
`routes.official_source_url`). Everywhere else it says **find official site**:
check the link before writing to anyone. Many networks are run by volunteers,
municipalities or small companies, and their sites change.

Status on the site was checked against the `routes` table on 2026-11-29.

## Status legend

| Mark | Meaning |
|------|---------|
| **On site** | At least one published route from this network exists. Today these are usually a single long-distance overview route, not the individual sections. |
| **Partial** | There is a draft, pending or test entry, or only community routes in the same area. |
| **None** | Nothing on the site yet. |

None of the existing network routes have a managing organization set
(`managed_by_organization_id` is empty) except Καλλιστώ. Importing a network
through the new tool sets it, so do that when the sections arrive.

## Networks

| Network | Area | Maintainer to approach | Official site | On AltaRoam |
|---|---|---|---|---|
| **Menalon Trail** | Mainalo, Arcadia (~75 km, 8 sections Stemnitsa → Lagkadia) | Menalon Trail team (certified Leading Quality Trail, ERA) together with the local municipalities | https://menalontrail.eu/ | **On site**: #3673 «Menalon Trail 75 km — Στεμνίτσα έως Λαγκάδια» (certified, published). Community routes nearby: #3276, #3277. Sections not imported yet. |
| **Peloponnese Trails, Argolis Trail** | Argolis (~97 km) | Peloponnese Trails (the network behind the Argolis Trail) | https://peloponnesetrails.com/en/trail/48 | **Partial**: #3683 «Argolis Trail — 96,9 km» (pending). Ask for the whole Peloponnese Trails catalogue, not only Argolis. |
| **Andros Routes** | Andros, Cyclades (100 km Andros Route + numbered local paths) | Andros Routes (volunteer path-restoration group, ERA certified) | https://www.androsroutes.gr/el/andros-route/ | **On site**: #3675 «Andros Route — 100 km» (certified). The ~20 numbered local routes are not imported. |
| **Lefkada Trail** | Lefkada, Ionian (80 km + local loops) | Lefkada Trails team | https://lefkadatrails.com/2022/07/10/the-lefkada-trail/ | **On site**: #3617 «The Lefkada Trail — 80 km» (published). Also #3664 (draft loop, Klousouria gorge) and #3689 (test entry, delete it before importing). |
| **Corfu Trail** | Corfu, north to south (~180 km, multi-day) | Corfu Trail maintainers / Municipality of Corfu tourism office | https://visit.corfu.gr/activities/corfu-trail/ (municipal tourism page; **find official site** of the trail maintainers) | **Partial**: #3681 «Corfu Trail — 180 km» (official, pending). Ask for the GPX of each daily stage. |
| **URSA Trail** | Metsovo, Epirus (race courses) | URSA Trail organizers | https://www.ursatrail.gr/diadromi/ursa-trail-40km/perigrafi-profil/ | **On site**: #3663 «URSA Trail 40 km — Μέτσοβο». These are race courses, so ask whether shorter courses can be published as hiking routes. |
| **Zagori / Vikos–Aoös** | Zagori, Vikos Gorge, Tymfi, Aoös (numbered O-paths) | NECCA (ΟΦΥΠΕΚΑ) unit for the Northern Pindos National Park, Municipality of Zagori, Vikos–Aoös UNESCO Geopark, EOS Ioanninon | **find official site** | **None** for Zagori. Nearby: #3137 Δρακόλιμνη Σμόλικα (certified). This is the network with the most demand. |
| **Mt Olympus / E4 section** | Olympus National Park (Prionia, Enipeas, refuges) | NECCA (ΟΦΥΠΕΚΑ) unit for Olympus, EOS Litochorou, SEO | **find official site** | **Partial**: #3448 «Ενιπέας» (community). There is no official Olympus path set yet. |
| **E4 (mainland sections)** | Pindos → Peloponnese | Hellenic Federation of Mountaineering & Climbing (ΕΟΟΑ), the E4 section clubs, ERA for the European overview | **find official site** (ERA E-path pages: era-ewv-ferp.org) | **None** for E4. #3687 «E6 Greece – TEST» is a draft test entry for E6. |
| **E4 Crete** | Crete west → east (~ 500+ km across the Lefka Ori, Psiloritis, Dikti) | EOS Chanion, EOS Irakliou and the other Cretan EOS clubs that maintain the waymarking | **find official site** | **Partial**: #3086 «Διάσχιση στα Λευκά Όρη» (community). |
| **Mt Parnitha** | Attica (Parnitha National Park path network, refuges Bafi / Flambouri) | NECCA (ΟΦΥΠΕΚΑ) unit for Parnitha; EOS Acharnon / Athens clubs that maintain the paths | **find official site** | **None**. |
| **Sifnos trails** | Sifnos, Cyclades (municipal numbered path network) | Municipality of Sifnos (path network project) | **find official site** | **None**. |
| **Tinos trails** | Tinos, Cyclades (numbered paths between the villages) | Municipality of Tinos and local path volunteers | **find official site** | **None**. |
| **Naxos trails** | Naxos, Cyclades (numbered paths, Tragaea, Mt Zas) | Municipality of Naxos / local path groups | **find official site** | **None**. |
| **Paths of Greece** | Several regions (Pelion, Kythira, Crete, Cyclades …) | Paths of Greece (volunteer network that builds and certifies local trails) | **find official site** | **None** directly. Πήλιο: #3093 (certified), #3713 (draft). |
| **Μονοπάτι της Συνύπαρξης** | Aspropotamos, Trikala | Καλλιστώ (already an EcoSystem organization) | n/a | **On site**: #3453 (official, published), #3451 and #3452 (pending). This is the only network already linked to its organization. |

Other networks to consider later: Kythira trails, Chios Mastic Trails,
Samothraki (we have #3401), the Pelion old paths (kalderimia), Mt Pangaio (#3295),
Kissavos / Ossa, Vermio / Kaimaktsalan (#2987, #3236), Taygetos (EOS Spartis).

## What to ask for

Send one request per maintainer. Ask for:

1. **One GPX file per section or route.** A single huge GPX with everything
   merged is much less useful. A `.zip` of the files is fine.
   - Tracks (`<trk>`), not only waypoints. GPX 1.0 or 1.1 with a `creator`
     attribute. Most exports from Garmin, Wikiloc, Komoot, OsmAnd, QGIS and
     GPS Visualizer have one. Up to 8 MB per file.
   - Each file named or titled the way the network itself refers to it
     (e.g. `M3 Dimitsana–Zatouna`).
2. **A list of sections** (spreadsheet or plain text): file name, official
   name in Greek (English too if they have it), short description,
   difficulty, network code/ref, link to the official page of that section,
   current status (open / partially open / closed / seasonal).
   This becomes the import manifest (see below).
3. **Photos** they are happy for us to use, with photographer credit.
4. **Who to contact for updates** (closures, re-routing, maintenance dates),
   so that the Trail Passport fields stay current.
5. **Permission and licence.** Ask for an explicit written statement. Suggested wording:

   > «Ο/Η [φορέας] παραχωρεί στην AltaRoam το δικαίωμα να δημοσιεύει,
   > να προβάλλει σε χάρτες και να διαθέτει για λήψη (GPX) στους χρήστες
   > της ιστοσελίδας και της εφαρμογής της τα αρχεία διαδρομών και τις
   > περιγραφές του δικτύου [όνομα], με αναφορά του [φορέα] ως φορέα
   > διαχείρισης και σύνδεσμο προς την επίσημη σελίδα του. Η άδεια
   > μπορεί να ανακληθεί με έγγραφη ειδοποίηση.»

   In English: *"[Organization] grants AltaRoam permission to publish, display on maps
   and offer for download (GPX) to users of its website and app the route files and
   descriptions of the [network] network, credited to [organization] as the
   managing body with a link to its official page. The permission can be withdrawn by
   written notice."*

   If they already publish under an open licence (CC BY 4.0, ODbL), ask them to
   confirm it in writing and keep the email. Never import GPX that was
   only scraped from a third-party platform (Wikiloc, AllTrails …) without
   the maintainer's permission.

Keep the permission email with the organization's records. When reviewing the
imported routes, note the licence in the route's verification note and keep
the official source URL filled in.

## Importing a network (admin workflow)

1. **Create or find the organization.** Go to *EcoSystem* in `/admin`. If the
   maintainer has no profile, you can also create a draft one directly on the
   import screen (step 3).
2. **Prepare the files.** Put all GPX files in one folder (or a `.zip`).
   Optionally write a manifest as CSV (UTF-8, comma or semicolon) or JSON:

   ```csv
   file,title,title_en,description,difficulty,network,ref,official_source_url,trail_status
   M1.gpx,Στεμνίτσα – Δημητσάνα,Stemnitsa – Dimitsana,"Σύντομη περιγραφή…",moderate,Menalon Trail,M1,https://menalontrail.eu/,open
   ```

   - `file` matches the GPX file name (with or without `.gpx`).
   - `difficulty`: `easy` / `moderate` / `hard` (or Εύκολη / Μέτρια / Δύσκολη, 1–3).
   - `trail_status`: `open`, `partially_open`, `closed`, `seasonal`, `development`, `unknown`.
   - Leave out anything you don't have. Trail Intelligence fills in difficulty,
     duration, season, route type, location and region, and suggests landmarks.
3. **Run the import.** In `/admin` go to *Εισαγωγές → Δίκτυο μονοπατιών*
   (`/admin/imports/trail-network`):
   - pick the organization (or type a new name),
   - select all the GPX files and/or the zip, plus the manifest,
   - set the network's official page and the default trail status,
   - keep *Γεωαναφορά μέσω OpenStreetMap* on for location, region and landmarks
     (about 10 s per file),
   - tick *AI κείμενο* only if an AI key is configured and you want draft Greek text.
   Batches larger than 3 files, or any batch with AI, run on the queue. A worker
   must be running (`php artisan queue:work`). The page shows live progress.
4. **Read the results table.** Each file is *created*, *skipped as duplicate*
   (same GPX, or same start and end within 100 m and length within 5 % of an
   existing route), or *failed* with the reason (invalid or non-strict GPX,
   over 8 MB, not a .gpx). Fix failed files and re-upload only those. Running
   the same batch again is safe because duplicates are skipped.
5. **Review the drafts.** The routes are created as **draft**, source
   *Official*, managed by the organization and listed as its partner. In
   *Διαδρομές* (filter source = Official, status = Draft) check the title,
   text, difficulty, region and Trail Passport fields, add photos, then publish.
   The import details (batch, file, ref, suggestions, warnings) are kept in
   `meta.import` of each route.
6. **Retire the old overview routes.** Where a network already has a single
   overview route (Menalon, Andros, Lefkada, Corfu, Argolis), decide whether it
   becomes the multi-day "parent" (format = multi-day, stages linking to the
   imported sections) or gets replaced. Delete the TEST entries (#3687, #3689).

### Command line

The same import from the server shell:

```bash
# check first (writes nothing: no routes, no files, no import log)
php artisan altaroam:import-trail-network menalon-trail /path/to/menalon --manifest=/path/to/menalon/manifest.csv --dry-run

# import (organization = id, slug or exact title)
php artisan altaroam:import-trail-network menalon-trail /path/to/menalon.zip --manifest=manifest.csv --user=editor@example.com
#   --ai              also write AI text (needs OPENAI_API_KEY / GEMINI_API_KEY)
#   --no-geo          skip OpenStreetMap lookups (fast, offline)
#   --trail-status=open   --source-url=https://…
```

## Refuges (CSV)

Refuge data from clubs (EOS / ΕΟΟΑ lists, refuge keepers) can be merged with
*Εισαγωγές → Καταφύγια CSV* (`/admin/imports/refuges`):

1. **Export** the current list (UTF-8 with BOM, so Excel shows the Greek
   correctly). Columns: `id, title, slug, region, mountain, location, elevation_m,
   beds, status, notes, contact_info, latitude, longitude, title_en`.
2. Edit it or merge the club's data into it. Keep the `id` column for existing refuges.
3. **Upload** it. The preview shows new, changed, unchanged and error rows
   before anything is written. Empty cells never erase data unless you tick
   *Καθαρισμός τιμών*. Unknown regions are errors unless you tick
   *Δημιουργία νέων περιοχών*.
4. **Confirm** to apply. Every import is logged (who, when, counts) in `import_logs`.

CLI: `php artisan altaroam:refuges-csv export refuges.csv` and
`php artisan altaroam:refuges-csv import refuges.csv --dry-run` (then without
`--dry-run`; add `--clear` / `--create-regions` when needed).
