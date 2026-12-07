@if ($resources)
    <div class="alt-eco-resource-buttons">
        @foreach ($resources as $resource)
            <a href="{{ $resource['url'] }}" target="_blank" rel="noopener"><span>{{ $resource['icon'] }}</span>{{ $resource['title'] }}</a>
        @endforeach
    </div>
@endif
