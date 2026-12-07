{{-- Live weather at the refuge (needs refuges.latitude/longitude; renders nothing until they exist and are filled) --}}
@php
    [$condLat] = \App\Http\Controllers\Conditions\ConditionsController::refugeCoordinates($refuge);
@endphp
@if ($condLat !== null && \Illuminate\Support\Facades\Route::has('conditions.refuge'))
    @include('conditions.card', [
        'condUrl' => route('conditions.refuge', $refuge),
        'condTitle' => __('conditions.title_refuge'),
        'condClass' => 'alt-refuge-panel ar-cond--refuge',
    ])
@endif
