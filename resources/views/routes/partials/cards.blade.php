@foreach ($routes as $route)
    @include('routes.partials.card', ['route' => $route, 'eager' => false])
@endforeach
