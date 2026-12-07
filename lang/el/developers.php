<?php

return [
    'meta_title' => 'Developers: ανοιχτά δεδομένα & ενσωμάτωση',
    'meta_description' => 'Δωρεάν API μόνο ανάγνωσης σε JSON και GeoJSON για τις πεζοπορικές διαδρομές, τα ορειβατικά καταφύγια, τις περιοχές και τα σημεία νερού του AltaRoam, λήψη GPX και ενσωματώσιμοι χάρτες διαδρομών.',
    'kicker' => 'Developers',
    'title' => 'Ανοιχτά δεδομένα & ενσωμάτωση',
    'intro' => 'Το AltaRoam δημοσιεύει τις πεζοπορικές διαδρομές, τα ορειβατικά καταφύγια, τις περιοχές και τα σημεία νερού ως ανοιχτά δεδομένα. Χρησιμοποιήστε το API μόνο ανάγνωσης για εφαρμογές, χάρτες και έρευνα, ή ενσωματώστε έναν διαδραστικό 3D χάρτη διαδρομής στη δική σας σελίδα.',
    'nav' => ['api' => 'API', 'endpoints' => 'Endpoints', 'embeds' => 'Ενσωμάτωση', 'licence' => 'Άδεια χρήσης', 'offline' => 'Offline'],

    'attribution_line' => 'Δεδομένα: AltaRoam (altaroam.com). Δεδομένα από το OpenStreetMap © OpenStreetMap contributors, ODbL 1.0.',

    'api_title' => 'Το API με μια ματιά',
    'api_points' => [
        'Βασικό URL: :base. Δεν χρειάζεται κλειδί ή εγγραφή.',
        'Μόνο ανάγνωση: μόνο GET (και HEAD). Απαντήσεις JSON σε UTF-8· τα endpoints GeoJSON επιστρέφουν application/geo+json.',
        'Επιστρέφεται μόνο δημοσιευμένο περιεχόμενο. Τα κείμενα είναι στα ελληνικά· προσθέστε ?lang=en για αγγλικά όπου υπάρχει μετάφραση.',
        'Το CORS είναι ανοιχτό (Access-Control-Allow-Origin: *), οπότε μπορείτε να το καλέσετε απευθείας από τον browser.',
        'Όριο: :limit αιτήματα το λεπτό ανά διεύθυνση IP. Πάνω από αυτό επιστρέφεται 429 με κεφαλίδα Retry-After.',
        'Οι απαντήσεις αποθηκεύονται προσωρινά για λίγα λεπτά και έχουν κεφαλίδες ETag και Last-Modified. Στείλτε If-None-Match ή If-Modified-Since για απάντηση 304 Not Modified.',
        'Οι λίστες σελιδοποιούνται με ?page= και ?per_page= (έως 100)· τα πεδία meta και links δίνουν σύνολα και URL επόμενης/προηγούμενης σελίδας.',
    ],

    'endpoints_title' => 'Endpoints',
    'endpoint_head' => ['Endpoint', 'Επιστρέφει'],
    'endpoints' => [
        '/api/v1' => 'Έγγραφο με τα URL όλων των endpoints.',
        '/api/v1/routes' => 'Πεζοπορικές διαδρομές (σελιδοποιημένες). Φίλτρα: region, difficulty (easy|moderate|hard), activity, format (single|multi_day), source (official|certified|community), min_km, max_km, q (αναζήτηση τίτλου), bbox, updated_since, sort (published, updated, distance, title· με - για φθίνουσα σειρά).',
        '/api/v1/routes/{slug}' => 'Μία διαδρομή με περιγραφή, όρια (bbox) και το GeoJSON της (ίχνος, αφετηρία/τέλος, σημεία νερού, κορυφές).',
        '/api/v1/routes/{slug}/geojson' => 'Η διαδρομή ως GeoJSON FeatureCollection.',
        '/api/v1/routes/{slug}/gpx' => 'Το αρχικό αρχείο GPX.',
        '/api/v1/refuges' => 'Ορειβατικά καταφύγια (σελιδοποιημένα). Φίλτρα: region, q, min_elevation, bbox.',
        '/api/v1/refuges/{slug}' => 'Ένα καταφύγιο.',
        '/api/v1/regions' => 'Περιοχές διαδρομών και καταφυγίων με τον αριθμό δημοσιευμένων (?type=routes|refuges).',
        '/api/v1/water-points' => 'Σημεία νερού κατά μήκος διαδρομών (σελιδοποιημένα, per_page έως 500). Φίλτρα: route (slug), source (osm|altaroam), bbox.',
        '/api/v1/geojson/routes' => 'Όλες οι διαδρομές ως FeatureCollection με τις αφετηρίες, ή απλοποιημένα ίχνη με ?geometry=track. Φίλτρα: region, difficulty.',
        '/api/v1/geojson/refuges' => 'Όλα τα καταφύγια με συντεταγμένες ως FeatureCollection.',
        '/api/v1/geojson/water-points' => 'Όλα τα σημεία νερού ως FeatureCollection.',
    ],
    'bbox_note' => 'Το bbox είναι minLng,minLat,maxLng,maxLat σε WGS 84 (π.χ. 20.5,39.5,21.5,40.2). Οι συντεταγμένες στο GeoJSON είναι [γεωγρ. μήκος, γεωγρ. πλάτος].',
    'example_title' => 'Παράδειγμα',
    'example_response' => 'Κάθε εγγραφή έχει πεδίο licence και συνδέσμους προς τη σελίδα της στα ελληνικά και αγγλικά, το GeoJSON, το GPX και το embed:',

    'embeds_title' => 'Ενσωμάτωση διαδρομής ή καταφυγίου',
    'embeds_intro' => 'Κάθε διαδρομή έχει κουμπί «Ενσωμάτωση» με ζωντανή προεπισκόπηση και έτοιμο κώδικα. Μπορείτε επίσης να γράψετε το iframe μόνοι σας:',
    'embed_params_title' => 'Προαιρετικές παράμετροι',
    'embed_params' => [
        'lang' => 'el (προεπιλογή) ή en.',
        'height' => 'Ύψος σε pixels, 240–1200 (προεπιλογή 480). Βάλτε την ίδια τιμή στο ύψος του iframe.',
        'profile' => '1 (προεπιλογή) δείχνει το υψομετρικό προφίλ κάτω από τον χάρτη, 0 το κρύβει.',
        'theme' => 'dark (προεπιλογή) ή light.',
    ],
    'embed_refuge' => 'Τα καταφύγια λειτουργούν με τον ίδιο τρόπο στο /embed/refuges/{slug} (χάρτης, υψόμετρο, βουνό, περιοχή, κλίνες).',
    'embed_note' => 'Η ενσωμάτωση είναι δωρεάν για κάθε ιστότοπο, και εμπορικό. Αφήστε ορατό τον σύνδεσμο «Άνοιγμα στο AltaRoam» και την αναφορά του χάρτη.',

    'licence_title' => 'Άδεια χρήσης & αναφορά',
    'licence_content' => 'Το περιεχόμενο του AltaRoam — περιγραφές διαδρομών, επιμελημένα δεδομένα και ίχνη GPX της κοινότητας — διατίθεται με άδεια :licence. Αναφέρετε «AltaRoam (altaroam.com)» με σύνδεσμο προς τη σελίδα της διαδρομής ή του καταφυγίου.',
    'licence_osm' => 'Τα δεδομένα από το OpenStreetMap — διαδρομές από σχέσεις OSM, πηγές νερού και κορυφές του OSM, συντεταγμένες καταφυγίων που αντιστοιχίστηκαν στο OSM — είναι © OpenStreetMap contributors με άδεια :licence. Αυτές οι εγγραφές έχουν "osm_derived": true και άδεια ODbL στο licence.geometry. Αν τα αναδιανέμετε, κρατήστε την αναφορά και διαθέστε τις παράγωγες βάσεις δεδομένων με ODbL.',
    'licence_maps' => 'Τα πλακίδια χάρτη στις ενσωματώσεις προέρχονται από το OpenFreeMap (© OpenMapTiles, © OpenStreetMap contributors) και το ανάγλυφο από τα Mapzen/AWS Terrain Tiles. Δεν αποτελούν μέρος αυτού του API· αν τα χρησιμοποιήσετε απευθείας, ακολουθήστε τους δικούς τους όρους.',
    'licence_safety' => 'Οι συνθήκες στα μονοπάτια αλλάζουν. Τα δεδομένα παρέχονται ως έχουν, χωρίς εγγύηση: ελέγχετε πάντα τις συνθήκες, τον καιρό και τις επίσημες πηγές πριν ξεκινήσετε.',

    'offline_title' => 'Διαδρομές εκτός σύνδεσης',
    'offline_text' => 'Σε κάθε διαδρομή, η «Αποθήκευση εκτός σύνδεσης» κρατά στη συσκευή σας τη σελίδα, το GPX, τις φωτογραφίες και τον χάρτη με το ανάγλυφο γύρω από το ίχνος. Οι αποθηκευμένες διαδρομές εμφανίζονται στη σελίδα :link και ανοίγουν χωρίς σήμα.',

    'contact' => 'Φτιάχνετε κάτι με τα δεδομένα του AltaRoam; Θα χαρούμε να το μάθουμε — :link.',
    'contact_link' => 'επικοινωνήστε μαζί μας',
];
