{{-- Trip planner app (public/planner-v2), framed by trips/plan-v2.blade.php (the /trips/plan page). Markup from the AltaRoam Trip Planner prototype. --}}
@verbatim
<!doctype html>
<html lang="el">
<head>
  <meta charset="utf-8">
  <base href="/planner-v2/">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#0b1823">
  <meta name="description" content="Σχεδίασε και σύγκρινε πεζοπορικές εκδρομές σε όλη την Ελλάδα με το AltaRoam Trip Planner.">
  <title>Trip Planner · AltaRoam</title>
  <link rel="icon" href="icon.svg" type="image/svg+xml">
  @endverbatim
  {{-- ?v= changes with the files: hosts cache these for a year (SiteGround: max-age=31536000) --}}
  <link rel="stylesheet" href="vendor/leaflet.css">
  <link rel="stylesheet" href="css/base.css?v={{ $v }}">
  <link rel="stylesheet" href="route-planner/navigation.css?v={{ $v }}">
  <link rel="stylesheet" href="css/c.css?v={{ $v }}">
  <link rel="stylesheet" href="css/site-frame.css?v={{ $v }}">
  @verbatim
</head>
<body>
  <header class="topbar">
    <div class="top-inner">
      <a class="brand" href="./" aria-label="AltaRoam Trip Planner"><img src="icon.svg" alt="" width="34" height="34"><strong>Alta<span>Roam</span></strong></a>
      <nav class="tabs" id="tabs" aria-label="Κύρια πλοήγηση">
        <button type="button" class="tab active" data-view="planner"><i data-icon="map"></i><span>Σχεδιασμός</span></button>
        <button type="button" class="tab" data-view="saved"><i data-icon="bookmark"></i><span>Τα πλάνα μου</span></button>
        <button type="button" class="tab" data-view="compare"><i data-icon="compare"></i><span>Σύγκριση</span></button>
        <button type="button" class="tab help-tab" data-view="help" title="Οδηγός χρήσης"><i data-icon="help"></i><span>Βοήθεια</span></button>
      </nav>
      <div class="top-actions">
        <button type="button" id="importGpxBtn" class="button subtle new-plan edit" aria-label="Εισαγωγή GPX"><i data-icon="upload"></i><span>Εισαγωγή GPX</span></button>
        <button class="button subtle new-plan edit" id="newPlanBtn" type="button" aria-label="Νέο πλάνο"><i data-icon="plus"></i><span>Νέο πλάνο</span></button>
      </div>
    </div>
    <nav class="planner-nav" aria-label="Εργαλεία σχεδιασμού">
      <div class="planner-nav-inner">
        <a aria-current="page" href="/trips/plan">Σχεδιασμός</a>
        <a href="route-planner/trip.html">Trail Mode</a>
      </div>
    </nav>
  </header>

  <main>
    <div id="viewBanner" class="banner" hidden><span id="viewInfo">Προβολή μόνο</span> <button id="viewCopy" class="button primary" type="button"><i data-icon="plus"></i> Προσθήκη στα πλάνα μου</button></div>
    <div id="netState" class="banner net" hidden></div>


    <!-- ΣΧΕΔΙΑΣΜΟΣ -->
    <section id="view-planner" class="view">
      <nav class="mobile-tabs" aria-label="Προβολές σχεδιασμού">
        <button type="button" data-mobile="trails"><i data-icon="list"></i> Μονοπάτια</button>
        <button type="button" data-mobile="map" class="active"><i data-icon="map"></i> Χάρτης</button>
        <button type="button" data-mobile="plan"><i data-icon="layers"></i> Πλάνο <span id="tabPlanN" class="pill"></span></button>
      </nav>
      <div class="workbench" id="workbench" data-mobile-view="map">

        <section class="panel library-panel" id="tab-catalog" aria-labelledby="trails-heading">
          <div class="panel-head">
            <h2 id="trails-heading"><i data-icon="route"></i> Μονοπάτια <a class="help-q" data-help="s4" title="Βοήθεια" aria-label="Βοήθεια: πώς βρίσκεις μονοπάτι">?</a></h2>
            <button class="icon-button" id="toggleFilters" type="button" aria-label="Φίλτρα" aria-expanded="false"><i data-icon="filter"></i></button>
          </div>
          <div class="search-wrap"><i data-icon="search"></i><input id="q" type="search" placeholder="Αναζήτηση μονοπατιού" aria-label="Αναζήτηση μονοπατιού" autocomplete="off"></div>
          <div id="filters" class="filters" hidden>
            <label>Περιοχή<select id="fRegion"><option value="">Όλες</option></select></label>
            <label>Δυσκολία<select id="fDiff"><option value="">Όλες</option></select></label>
            <label>Τύπος<select id="fType"><option value="">Όλοι</option><option value="loop">Κυκλική</option><option value="linear">Γραμμική</option><option value="multi">Πολυήμερη / με σκέλη</option><option value="unknown">Άγνωστος</option></select></label>
            <label>Μήκος από (χλμ)<input id="fMin" type="number" min="0" step="1" inputmode="decimal" placeholder="0"></label>
            <label>έως (χλμ)<input id="fMax" type="number" min="0" step="1" inputmode="decimal" placeholder="∞"></label>
            <fieldset class="chips"><legend>Επιβεβαίωση</legend>
              <label class="chip official"><input type="checkbox" value="official" checked> Επίσημη / διαχειριζόμενη</label>
              <label class="chip verified"><input type="checkbox" value="verified" checked> Επαληθευμένη</label>
              <label class="chip community"><input type="checkbox" value="community" checked> Κοινοτική</label>
            </fieldset>
            <label class="inline"><input id="fGeom" type="checkbox"> Μόνο με διαθέσιμη χάραξη</label>
            <label class="inline"><input id="fView" type="checkbox"> Μόνο όσα φαίνονται στον χάρτη</label>
          </div>
          <div class="results-head"><small id="catCount"></small>
            <span class="row"><button id="catImportBtn" class="text-button" type="button">Εισαγωγή καταλόγου</button><button id="catClear" class="text-button" type="button">Καθαρισμός OSM</button></span></div>
          <input id="catFile" type="file" accept=".json,.geojson,application/json" hidden>
          <ul id="catList" class="trail-list"></ul>
        </section>

        <section class="panel map-panel" aria-label="Χάρτης μονοπατιών της Ελλάδας">
          <div id="map"></div>
          <div class="map-toolbar" id="mapTools">
            <button type="button" class="map-button area-button" id="hereBtn" title="Αναζήτηση μονοπατιών OSM στην περιοχή του χάρτη"><i data-icon="search"></i> <span>Μονοπάτια εδώ</span></button>
          </div>
          <label id="baseSw" class="map-style-control"></label>
          <div id="modeBar" hidden></div>
          <div id="detail" hidden></div>
          <div id="legend" class="map-legend" aria-label="Υπόμνημα">
            <span class="k-site"><b></b> AltaRoam</span><span class="k-long"><b></b> Μεγάλες διαδρομές</span><span class="k-osm"><b></b> OpenStreetMap</span><span class="selected"><b></b> Στο πλάνο</span>
            <span class="tog"><i class="lg road"></i>Δρόμος</span><span class="tog"><i class="lg unk"></i>Άγνωστη επιφάνεια</span><span><i class="lg gap"></i>Κενό &gt;25 μ</span>
            <span title="Σημεία του OpenStreetMap έως 150 μ. από το πλάνο (με ζουμ)"><i class="lg-poi poi-water"><svg viewBox="0 0 24 24"><path d="M12 3s6 6.6 6 11a6 6 0 0 1-12 0c0-4.4 6-11 6-11Z"/></svg></i>Νερό <i class="lg-poi poi-viewpoint"><svg viewBox="0 0 24 24"><path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z"/><circle cx="12" cy="12" r="2.8"/></svg></i>Θέα <i class="lg-poi poi-hut"><svg viewBox="0 0 24 24"><path d="M3 11.5 12 4l9 7.5M5.5 10v9.5h13V10M10 19.5v-5h4v5"/></svg></i>Καταφύγιο</span>
          </div>
        </section>

        <section class="panel plan-panel" id="tab-plan" aria-labelledby="plan-heading">
          <div class="panel-head">
            <h2 id="plan-heading"><i data-icon="layers"></i> Το πλάνο μου <a class="help-q" data-help="s7" title="Βοήθεια" aria-label="Βοήθεια: το πλάνο σου">?</a></h2>
            <span id="saveState" class="draft"></span>
          </div>
          <label class="sr-only" for="planName">Όνομα εκδρομής</label>
          <input id="planName" class="plan-input" maxlength="80" placeholder="Όνομα εκδρομής">
          <div class="plan-tools edit">
            <button id="undoBtn" class="button subtle" type="button">Αναίρεση</button>
            <button id="shareBtn" class="button subtle" type="button" title="Κοινοποίηση με σύνδεσμο">Κοινοποίηση</button>
            <div class="more-wrap">
              <button id="moreBtn" class="button subtle" type="button" aria-haspopup="true">Περισσότερα</button>
              <div id="moreMenu" class="menu" hidden>
                <button data-act="new" type="button">Νέο κενό πλάνο</button>
                <button data-act="dup" type="button">Αντίγραφο αυτού του πλάνου</button>
                <button data-act="gpxOut" type="button">Εξαγωγή GPX</button>
                <button data-act="gpxIn" type="button">Εισαγωγή GPX</button>
                <button data-act="share" type="button">Κοινοποίηση με σύνδεσμο</button>
                <button data-act="clear" type="button">Άδειασμα σκελών</button>
              </div>
            </div>
          </div>
          <input id="gpxFile" type="file" accept=".gpx,application/gpx+xml" hidden multiple>
          <p id="planNote" class="plan-note" hidden></p>

          <div class="plan-scroll" id="plan-content">
            <div id="totals" class="card"></div>
            <div class="card">
              <div class="row between"><h3>Υψομετρικό προφίλ</h3><span id="profInfo" class="small muted"></span></div>
              <div id="profWrap"><canvas id="profile" height="150"></canvas></div>
              <div id="surfBars"></div>
            </div>
            <div class="card edit">
              <h3>Χωρισμός σε ημέρες <a class="help-q" data-help="split" title="Βοήθεια" aria-label="Βοήθεια: χωρισμός σε ημέρες">?</a></h3>
              <div class="row wrap">
                <label class="inline">Στόχος <input id="splitVal" type="number" min="1" step="0.5" value="15" inputmode="decimal"></label>
                <select id="splitUnit" aria-label="Μονάδα"><option value="km">χλμ την ημέρα</option><option value="h">ώρες την ημέρα</option><option value="days">ημέρες συνολικά</option></select>
              </div>
              <label class="inline small" style="margin-top:6px"><input id="splitCut" type="checkbox" checked> Κόψιμο σκελών πολύ μεγαλύτερων από την ημέρα</label>
              <div class="row wrap" style="margin-top:6px"><button id="splitBtn" class="button subtle" type="button">Πρόταση χωρισμού</button><button id="addDayBtn" class="button subtle" type="button">+ Ημέρα</button></div>
              <p class="small muted">Μοιράζει τα σκέλη σε ημέρες κοντά στον στόχο. Με το κόψιμο, ένα σκέλος που δεν χωράει σε μία ημέρα χωρίζεται, όπου γίνεται πάνω σε χωριό ή σημείο του GPX. Ένα σκέλος το κόβεις και μόνος σου με το ⫽.</p>
            </div>
            <div id="days"></div>
          </div>

          <div class="plan-actions edit">
            <div class="add-actions">
              <button type="button" class="button subtle" data-mode="stop"><i data-icon="pin"></i> Σημείο</button>
              <button type="button" class="button subtle" data-mode="manual"><i data-icon="pencil"></i> Τμήμα</button>
              <button type="button" class="button subtle" data-mode="route"><i data-icon="route"></i> Χάραξη</button>
            </div>
            <button type="button" class="button subtle" id="tripOpen"><i data-icon="route"></i> GPX, κοινοποίηση και Trail Mode</button>
            <button type="button" class="button primary save-button" id="saveBtn"><i data-icon="bookmark"></i> Αποθήκευση πλάνου</button>
          </div>
        </section>
      </div>
    </section>

    <!-- ΤΑ ΠΛΑΝΑ ΜΟΥ -->
    <section id="view-saved" class="view" hidden>
      <div class="panel section-panel" id="tab-saved">
        <div class="section-head">
          <div><h2>Τα πλάνα μου <a class="help-q" data-help="s12" title="Βοήθεια" aria-label="Βοήθεια: αποθήκευση και πλάνα">?</a></h2><p id="savedNote">Αποθηκεύονται τοπικά σε αυτόν τον browser, χωρίς λογαριασμό. Τσέκαρε δύο ή περισσότερα για σύγκριση.</p></div>
          <button id="cmpBtn" class="button primary" type="button" disabled>Σύγκριση επιλεγμένων</button>
        </div>
        <ul id="savedList" class="saved-grid"></ul>
        <div class="card offline">
          <h3>Προβολή χωρίς σύνδεση</h3>
          <p class="small">Το τελευταίο ίχνος που άνοιξες κρατιέται τοπικά. Αφορά <b>μόνο το ίχνος</b>· το υπόβαθρο του χάρτη χρειάζεται σύνδεση. Για χρήση με GPS στο βουνό, άνοιξε το πλάνο στο Trail Mode.</p>
        </div>
      </div>
    </section>

    <!-- ΣΥΓΚΡΙΣΗ -->
    <section id="view-compare" class="view" hidden>
      <div class="panel section-panel">
        <div class="section-head"><div><h2>Σύγκριση εκδρομών <a class="help-q" data-help="s13" title="Βοήθεια" aria-label="Βοήθεια: σύγκριση πλάνων">?</a></h2><p>Διάλεξε δύο ή περισσότερα αποθηκευμένα πλάνα.</p></div></div>
        <div id="cmpPick" class="cmp-pick"></div>
        <div id="compare"></div>
        <div id="cmpMap" class="compare-map" aria-label="Χάρτης σύγκρισης εκδρομών"></div>
      </div>
    </section>

    <!-- ΒΟΗΘΕΙΑ: ο οδηγός χρήσης (ίδιο κείμενο με το PDF), φορτώνεται την πρώτη φορά -->
    <section id="view-help" class="view" hidden>
      <div class="panel section-panel help-panel">
        <div class="section-head help-head">
          <div><h2><i data-icon="help"></i> Οδηγός χρήσης</h2><p>Πώς δουλεύει ο σχεδιαστής, βήμα-βήμα. Τα <span class="help-q" aria-hidden="true">?</span> δίπλα στους τίτλους του σχεδιαστή σε φέρνουν εδώ, στη σωστή ενότητα.</p></div>
          <div class="row wrap"><button type="button" class="button subtle" id="helpTop">Περιεχόμενα</button><a class="button primary" id="helpPdf" download><i data-icon="upload" class="flip"></i> Λήψη PDF</a></div>
        </div>
        <div id="helpBody" class="guide"><p class="muted">Φόρτωση οδηγού…</p></div>
      </div>
    </section>

    <footer><span>AltaRoam Trip Planner · κατάλογος από το AltaRoam</span><button type="button" class="text-button" id="dataDetails">Πηγές και υπολογισμοί</button></footer>
  </main>

  <div id="toast" role="status" aria-live="polite"></div>
  <dialog id="dlg"><form method="dialog" id="dlgForm"><div id="dlgBody"></div><div class="row end" id="dlgBtns"></div></form></dialog>
  <dialog id="tripDlg" aria-labelledby="tripDlgTitle">
    <h2 id="tripDlgTitle">Εργαλεία εκδρομής <a class="help-q" data-help="s15" title="Βοήθεια" aria-label="Βοήθεια: Trail Mode">?</a></h2>
    <div id="tripCard" hidden><p class="small muted">Το πλάνο πηγαίνει ανά ημέρα στο Trail Mode, για χρήση με GPS και χωρίς σύνδεση.</p><div id="tripToolsRoot"></div></div>
    <div class="row end">
      <button type="button" class="button subtle" id="tripGpx">Λήψη GPX</button>
      <button type="button" class="button subtle" id="tripShare">Κοινοποίηση με σύνδεσμο</button>
      <form method="dialog"><button class="button primary">Κλείσιμο</button></form>
    </div>
  </dialog>

  @endverbatim
<script>
  window.ATP_VARIANT = "C";
  window.ATP_API = @js(url('/trips/plan-v2/api'));
  window.ATP_CSRF = @js(csrf_token());
  window.ATP_LOCALE = @js($locale);
  window.ATP_SHARE_BASE = @js(lroute('trips.plan', [], $locale));
  // Signed-in member: plans are kept in the account («Τα ταξίδια μου») as well as in the browser
  window.ATP_USER = @js(auth()->check() ? ['id' => auth()->id(), 'name' => auth()->user()->display_name] : null);
  window.ATP_LOGIN = @js(lroute('home', ['login' => 1], $locale));
  window.ATP_MY_TRIPS = @js(lroute('trips.index', [], $locale));
  window.ATP_HELP = @js(lroute('trips.plan_help', [], $locale));
  window.ATP_HELP_PDF = @js($helpPdf);
</script>
{{-- The modules import ./lib.js and ./icons.js: the import map gives them the same ?v= --}}
<script type="importmap">{!! json_encode(['imports' => [
    '/planner-v2/js/lib.js' => '/planner-v2/js/lib.js?v='.$v,
    '/planner-v2/js/icons.js' => '/planner-v2/js/icons.js?v='.$v,
]], JSON_UNESCAPED_SLASHES) !!}</script>
  <script src="vendor/leaflet.min.js"></script>
  <script defer src="route-planner/trip-data.js?v={{ $v }}"></script>
  <script defer src="route-planner/trip-tools.js?v={{ $v }}"></script>
  <script type="module" src="js/app.js?v={{ $v }}"></script>
</body>
</html>
