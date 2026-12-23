{{-- Live weather at the route start and at its highest point (App\Services\Weather\RoutePoints, Open-Meteo) --}}
@php
    // Previews of unpublished routes get the card too; the page and the endpoint both check who may see them
    $condRoutePoints = \Illuminate\Support\Facades\Route::has('conditions.route')
        ? \App\Services\Weather\RoutePoints::for($trail)
        : ['start' => null, 'summit' => null];
    $condPoints = [];
    if ($condRoutePoints['start']) {
        $condPoints[] = ['key' => 'start', 'label' => __('conditions.point_start'), 'url' => route('conditions.route', $trail)];
    }
    if ($condRoutePoints['summit']) {
        $condPoints[] = ['key' => 'summit', 'label' => __('conditions.point_summit'), 'url' => route('conditions.route', ['trail' => $trail, 'at' => 'summit'])];
    }
@endphp
@if ($condPoints)
    @include('conditions.card', [
        'condPoints' => $condPoints,
        'condTitle' => __('conditions.title'),
        'condClass' => 'ar-v3-side-card ar-cond--route',
    ])
@endif
