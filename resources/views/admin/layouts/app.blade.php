@php
    // Cached counters (App\Support\Perf\AdminCounts), flushed on model saves
    $counts = \App\Support\Perf\AdminCounts::all();
    $pending = [
        'routes' => $counts['routes_pending'],
        'reports' => $counts['trail_reports_pending'] + $counts['water_reports_pending'] + $counts['water_points_pending'],
        'user_reports' => $counts['user_reports_open'],
        'stay_requests' => \App\Models\RefugeRequest::where('status', 'new')->count(),
        'partner_inquiries' => \App\Models\PartnerInquiry::where('status', 'new')->count(),
    ];
    $nav = [
        null => [
            ['Πίνακας ελέγχου', 'admin.dashboard', 'M3 12l9-9 9 9M5 10v10h14V10'],
        ],
        'Περιεχόμενο' => [
            ['Διαδρομές', 'admin.routes.index', 'M4 19l5-14 4 9 3-5 4 10', $pending['routes']],
            ['Καταφύγια', 'admin.refuges.index', 'M3 20h18M5 20V10l7-6 7 6v10M10 20v-5h4v5'],
            ['Οδηγοί', 'admin.guides.index', 'M4 5h7v14H4zM13 5h7v14h-7z'],
            ['Δράσεις', 'admin.actions.index', 'M12 3v18M3 12h18'],
            ['EcoSystem', 'admin.organizations.index', 'M12 4a3 3 0 110 6 3 3 0 010-6zM5 20a7 7 0 0114 0'],
            ['Geo DB', 'admin.landscapes.index', 'M3 6l6-3 6 3 6-3v15l-6 3-6-3-6 3z'],
            ['Σελίδες', 'admin.pages.index', 'M6 3h9l3 3v15H6z'],
            ['Αρχική σελίδα', 'admin.homepage.edit', 'M3 12l9-9 9 9M9 21v-6h6v6'],
            ['Προειδοποιήσεις', 'admin.hazard-alerts.index', 'M12 9v4m0 4h.01M4.9 19h14.2a2 2 0 001.7-3L13.7 4a2 2 0 00-3.4 0L3.2 16a2 2 0 001.7 3z'],
        ],
        'Εκδηλώσεις & συνεργάτες' => [
            ['Εκδηλώσεις', 'admin.events.index', 'M5 5h14v15H5zM5 10h14M9 3v4M15 3v4'],
            ['Εγγραφές εκδηλώσεων', 'admin.event-registrations.index'],
            ['Αιτήματα διαμονής', 'admin.refuge-requests.index', 'M3 20h18M5 20V10l7-6 7 6v10', $pending['stay_requests']],
            ['Τοπικοί συνεργάτες', 'admin.partners.index', 'M12 2l3 7h7l-5.5 4 2 7-6.5-4.5L5.5 20l2-7L2 9h7z'],
            ['Αιτήσεις συνεργατών', 'admin.partner-inquiries.index', null, $pending['partner_inquiries']],
        ],
        'Ταξινομίες' => [
            ['Περιοχές διαδρομών', 'admin.route-regions.index'],
            ['Συλλογές διαδρομών', 'admin.route-collections.index'],
            ['Περιοχές καταφυγίων', 'admin.refuge-regions.index'],
            ['Δραστηριότητες', 'admin.activities.index'],
            ['Κατηγορίες δράσεων', 'admin.action-categories.index'],
            ['Τύποι φορέων', 'admin.organization-types.index'],
            ['Κατηγορίες φορέων', 'admin.organization-categories.index'],
        ],
        'Κοινότητα' => [
            ['Αναφορές μονοπατιών', 'admin.trail-reports.index', 'M12 9v4m0 4h.01M10.3 3.9L2 18a2 2 0 001.7 3h16.6a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z', $counts['trail_reports_pending']],
            ['Σημεία νερού', 'admin.water-points.index', 'M12 3s6 7 6 11a6 6 0 01-12 0c0-4 6-11 6-11z', $counts['water_points_pending']],
            ['Αναφορές νερού', 'admin.water-reports.index', null, $counts['water_reports_pending']],
            ['Πεζοπορίες κοινότητας', 'admin.hike-logs.index', null, $counts['hike_logs_reported'] ?? 0],
            ['Εξορμήσεις', 'admin.outings.index'],
            ['Αναφορές χρηστών', 'admin.user-reports.index', null, $pending['user_reports']],
            ['Κάρτες ασφαλείας', 'admin.emergency-cards.index'],
        ],
        'Χρήστες' => [
            ['Χρήστες', 'admin.users.index', 'M16 11a4 4 0 10-8 0 4 4 0 008 0zM4 21a8 8 0 0116 0'],
            ['Newsletter', 'admin.newsletter.index', 'M4 6h16v12H4zM4 6l8 7 8-7'],
            ['Μηνύματα', 'admin.contact-messages.index', 'M4 5h16v11H8l-4 4z'],
        ],
        'Σύστημα' => [
            ['Media', 'admin.media.index', 'M4 5h16v14H4zM4 15l4-4 4 4 3-3 5 5'],
            ['Redirects', 'admin.redirects.index', 'M5 12h14M13 6l6 6-6 6'],
            ['OpenStreetMap', 'admin.osm.index', 'M9 4L3 7v13l6-3 6 3 6-3V4l-6 3-6-3zM9 4v13M15 7v13', $counts['osm_refuges_unlocated']],
        ],
        'Εισαγωγές' => [
            ['Δίκτυο μονοπατιών', 'admin.imports.trail-network.index', 'M4 16v3h16v-3M12 4v11M7 10l5 5 5-5'],
            ['Καταφύγια CSV', 'admin.imports.refuges.index', 'M4 4h16v16H4zM4 10h16M10 4v16'],
        ],
        'AI εργαλεία' => [
            ['AI EcoSystem Builder', 'admin.ai.ecosystem', 'M12 3l2 5 5 2-5 2-2 5-2-5-5-2 5-2z'],
            ['Trail Intelligence', 'admin.ai.routes', 'M12 3l2 5 5 2-5 2-2 5-2-5-5-2 5-2z'],
        ],
    ];
    $isActive = function (string $name): bool {
        $prefix = preg_replace('/\.(index|edit)$/', '', $name);

        return request()->routeIs($name) || request()->routeIs($prefix.'.*');
    };
@endphp
<!DOCTYPE html>
<html lang="el" class="h-full bg-zinc-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ trim($__env->yieldContent('title', 'Admin')) }} · AltaRoam Admin</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="h-full font-sans text-zinc-900 antialiased" x-data="{ nav: false }">
<a href="#admin-main" class="sr-only focus:not-sr-only focus:fixed focus:left-3 focus:top-3 focus:z-50 focus:rounded-lg focus:bg-zinc-900 focus:px-4 focus:py-2 focus:text-white">Μετάβαση στο περιεχόμενο</a>
<div class="flex min-h-full">
    {{-- Sidebar --}}
    <aside class="fixed inset-y-0 left-0 z-40 w-64 -translate-x-full overflow-y-auto border-r border-zinc-200 bg-zinc-900 text-zinc-300 transition-transform lg:translate-x-0"
           :class="nav && 'translate-x-0'">
        <div class="flex h-14 items-center gap-2 border-b border-white/10 px-5">
            <a href="{{ route('admin.dashboard') }}" class="text-lg font-bold tracking-tight text-white">AltaRoam</a>
            <span class="a-badge bg-emerald-600/20 text-emerald-300">admin</span>
        </div>
        <nav class="space-y-5 px-3 py-4 text-sm">
            @foreach ($nav as $group => $items)
                <div>
                    @if ($group)
                        <p class="mb-1 px-2 text-[11px] font-semibold tracking-wider text-zinc-500 uppercase">{{ $group }}</p>
                    @endif
                    <ul class="space-y-0.5">
                        @foreach ($items as $item)
                            @php([$label, $name, $icon, $count] = $item + [null, null, null, 0])
                            @if (Route::has($name))
                                <li>
                                    <a href="{{ route($name) }}"
                                       @class(['flex items-center gap-2.5 rounded-md px-2 py-1.5 hover:bg-white/5 hover:text-white', 'bg-white/10 text-white' => $isActive($name)])>
                                        <svg class="h-4 w-4 shrink-0 opacity-70" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="{{ $icon ?? 'M9 6l6 6-6 6' }}"/></svg>
                                        <span class="flex-1 truncate">{{ $label }}</span>
                                        @if ($count)
                                            <span class="a-badge bg-amber-500 text-zinc-900">{{ $count }}</span>
                                        @endif
                                    </a>
                                </li>
                            @endif
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </nav>
    </aside>
    <div class="fixed inset-0 z-30 bg-black/40 lg:hidden" x-show="nav" x-cloak @click="nav = false"></div>

    {{-- Main --}}
    <div class="flex min-w-0 flex-1 flex-col lg:pl-64">
        <header class="sticky top-0 z-20 flex h-14 items-center gap-3 border-b border-zinc-200 bg-white/90 px-4 backdrop-blur sm:px-6">
            <button type="button" class="a-btn a-btn-sm lg:hidden" @click="nav = true" aria-label="Μενού">☰</button>
            <div class="min-w-0 flex-1 truncate text-sm text-zinc-500">@yield('breadcrumb')</div>
            <a href="{{ route('home') }}" target="_blank" class="hidden text-sm text-zinc-500 hover:text-zinc-900 sm:inline">Προβολή site ↗</a>
            <span class="text-sm font-medium">{{ auth()->user()->display_name }}</span>
            <span class="a-badge bg-zinc-100 text-zinc-600">{{ auth()->user()->role }}</span>
            @if (Route::has('logout'))
                <form method="POST" action="{{ route('logout') }}">@csrf<button class="text-sm text-zinc-500 hover:text-zinc-900">Έξοδος</button></form>
            @endif
        </header>

        <main id="admin-main" tabindex="-1" class="mx-auto w-full max-w-7xl flex-1 px-4 py-6 sm:px-6 focus:outline-none">
            @hasSection('heading')
                <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
                    <h1 class="text-2xl font-semibold tracking-tight">@yield('heading')</h1>
                    <div class="flex flex-wrap items-center gap-2">@yield('actions')</div>
                </div>
            @endif

            @if ($errors->any())
                <div class="mb-4 rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                    <p class="font-medium">Υπάρχουν σφάλματα στη φόρμα:</p>
                    <ul class="mt-1 list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</div>

<x-admin.toasts />
<x-admin.confirm-modal />
@stack('scripts')
</body>
</html>
