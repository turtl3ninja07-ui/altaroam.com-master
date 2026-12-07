@foreach ($routes as $route)
    @include('routes.partials.archive-card', ['route' => $route, 'eager' => false])
@endforeach
