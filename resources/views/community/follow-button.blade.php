{{-- Follow / unfollow a route region (email when a new route is published there) --}}
@php
    $following = isset(\App\Support\Community\Saved::regionIds()[$region->id]);
    $regionName = $region->tr('name');
    $followLabels = [
        'follow' => __('community.regions.follow', ['region' => $regionName]),
        'following' => __('community.regions.following', ['region' => $regionName]),
    ];
@endphp
@auth
    <form method="post" action="{{ route('regions.follow', $region->id) }}" class="ar-follow-form"
          x-data="arFollow({ following: @js($following), labels: @js($followLabels) })" @submit.prevent="toggle()">
        @csrf
        <input type="hidden" name="locale" value="{{ app()->getLocale() }}">
        <input type="hidden" name="following" value="{{ $following ? 0 : 1 }}" :value="following ? 0 : 1">
        <button type="submit" @class(['ar-follow-btn', 'is-following' => $following]) :class="{ 'is-following': following }"
                aria-pressed="{{ $following ? 'true' : 'false' }}" :aria-pressed="following ? 'true' : 'false'" :disabled="busy"
                title="{{ __('community.regions.follow_help') }}">
            <span aria-hidden="true" x-text="following ? '✓' : '＋'">{{ $following ? '✓' : '＋' }}</span>
            <span x-text="following ? labels.following : labels.follow">{{ $following ? $followLabels['following'] : $followLabels['follow'] }}</span>
        </button>
    </form>
@else
    <div class="ar-follow-form" x-data>
        <button type="button" class="ar-follow-btn" @click="$store.auth.open('login')" title="{{ __('community.regions.follow_help') }}">
            <span aria-hidden="true">＋</span> <span>{{ $followLabels['follow'] }}</span>
        </button>
    </div>
@endauth
