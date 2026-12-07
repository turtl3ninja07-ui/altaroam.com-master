{{-- Search results — port of the DB "search" template (ID 3631): query title + 3-col card grid + pagination. --}}
@php
    $routeNames = ['route' => 'routes.show', 'refuge' => 'refuges.show', 'guide' => 'guides.show', 'action' => 'actions.show', 'organization' => 'ecosystem.show'];
    $mediaUrl = function ($media, string $size = 'large') {
        if (! $media) {
            return null;
        }
        $file = $media->sizes[$size]['file'] ?? null;
        $dir = dirname($media->path);

        return upload_url($file ? ($dir === '.' ? $file : "{$dir}/{$file}") : $media->path);
    };
    $excerptOf = function (string $type, $model) {
        $text = match ($type) {
            'refuge' => collect([$model->tr('mountain'), $model->tr('location')])->filter()->implode(' · '),
            'organization' => $model->tr('subtitle') ?: $model->tr('mission'),
            'action' => $model->tr('excerpt') ?: $model->tr('subtitle'),
            'guide' => $model->tr('excerpt') ?: $model->tr('subtitle') ?: $model->tr('body'),
            default => $model->tr('excerpt') ?: $model->tr('overview') ?: $model->tr('description'),
        };

        return Str::words(trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $text)))), 22, '…');
    };
@endphp
<x-layouts.site :title="__('pages.search.meta_title')" body-class="search search-results" noindex
                class="wp-block-group ar-search-page">
    <h1 class="alignwide wp-block-query-title">{{ __('common.search_results', ['q' => $q]) }}</h1>

    <div class="wp-block-query alignwide">
        @if ($results->isEmpty())
            <div class="wp-block-query-no-results">
                <p class="ar-search-empty">{{ __('common.search_empty') }}</p>
            </div>
        @else
            <ul class="wp-block-post-template ar-search-grid">
                @foreach ($results as ['type' => $type, 'model' => $model, 'image' => $image])
                    @php
                        $url = lroute($routeNames[$type], $model);
                        $title = $model->tr('title');
                        $img = $image ? $mediaUrl($model->{$image}, $type === 'organization' ? 'medium' : 'large') : null;
                        $date = $type === 'refuge' || $type === 'organization' ? null : $model->published_at;
                        $excerpt = $excerptOf($type, $model);
                    @endphp
                    <li class="wp-block-post ar-search-card ar-search-card--{{ $type }}">
                        @if ($img)
                            <figure class="wp-block-post-featured-image">
                                <a href="{{ $url }}" tabindex="-1" aria-hidden="true">
                                    <img src="{{ $img }}" alt="" loading="lazy" decoding="async">
                                </a>
                            </figure>
                        @endif
                        <span class="ar-search-type">{{ __("pages.search.types.{$type}") }}</span>
                        <h3 class="wp-block-post-title"><a href="{{ $url }}">{{ $title }}</a></h3>
                        @if (filled($excerpt))
                            <div class="wp-block-post-excerpt">
                                <p class="wp-block-post-excerpt__excerpt">{{ $excerpt }}</p>
                                <p class="wp-block-post-excerpt__more-text"><a class="wp-block-post-excerpt__more-link" href="{{ $url }}">{{ __('pages.search.read_more') }}</a></p>
                            </div>
                        @endif
                        @if ($date)
                            <div class="wp-block-post-date">
                                <time datetime="{{ $date->toIso8601String() }}">{{ $date->locale(app()->getLocale())->isoFormat('D MMMM YYYY') }}</time>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>

            @if ($results->hasPages())
                <nav class="wp-block-query-pagination ar-search-pagination" aria-label="{{ __('pages.search.meta_title') }}">
                    @if ($results->onFirstPage())
                        <span class="wp-block-query-pagination-previous is-disabled" aria-hidden="true">←</span>
                    @else
                        <a class="wp-block-query-pagination-previous" href="{{ $results->previousPageUrl() }}" aria-label="{{ __('pages.search.previous') }}">←</a>
                    @endif
                    <div class="wp-block-query-pagination-numbers">
                        @foreach ($results->getUrlRange(1, $results->lastPage()) as $number => $pageUrl)
                            @if ($number === $results->currentPage())
                                <span aria-current="page" class="page-numbers current">{{ $number }}</span>
                            @else
                                <a class="page-numbers" href="{{ $pageUrl }}">{{ $number }}</a>
                            @endif
                        @endforeach
                    </div>
                    @if ($results->hasMorePages())
                        <a class="wp-block-query-pagination-next" href="{{ $results->nextPageUrl() }}" aria-label="{{ __('pages.search.next') }}">→</a>
                    @else
                        <span class="wp-block-query-pagination-next is-disabled" aria-hidden="true">→</span>
                    @endif
                </nav>
            @endif
        @endif
    </div>
</x-layouts.site>
