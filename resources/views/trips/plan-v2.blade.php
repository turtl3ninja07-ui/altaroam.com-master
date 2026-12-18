{{-- Trip planner v2: the planner app (trips.plan_v2.app) framed under the site header, next to v1 for comparison. --}}
<x-layouts.site
    :title="__('menu.trips_v2')"
    :description="__('trips.plan_description')"
    body-class="page ar-plan-v2-page">
    <style>
        .ar-plan-v2 { margin: 0; padding: 0; }
        .ar-plan-v2 iframe { display: block; width: 100%; height: 80vh; min-height: 560px; border: 0; background: #0b1823; }
    </style>
    <div class="ar-plan-v2">
        <iframe id="arPlanV2" title="{{ __('menu.trips_v2') }}" src="{{ route('trips.plan_v2.app', ['locale' => app()->getLocale()]) }}" allow="geolocation; clipboard-write; web-share"></iframe>
    </div>
    <script>
        (() => {
            const frame = document.getElementById('arPlanV2');
            // A shared plan (#s=code) or a self-contained link (#v=…) is opened by the app
            if (location.hash.length > 1) {
                frame.src = frame.src.split('#')[0] + location.hash;
                history.replaceState(null, '', location.pathname + location.search);
            }
            const fit = () => {
                const top = frame.getBoundingClientRect().top + window.scrollY;
                const tabbar = document.querySelector('.ar-tabbar');
                const bottom = tabbar && getComputedStyle(tabbar).display !== 'none' ? tabbar.offsetHeight : 0;
                frame.style.height = Math.max(560, window.innerHeight - top - bottom) + 'px';
            };
            fit();
            addEventListener('resize', fit);
        })();
    </script>
</x-layouts.site>
