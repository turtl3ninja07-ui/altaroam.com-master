@extends('admin.layouts.app')

@section('title', $resource::$label)
@section('heading', $resource::$label)
@section('breadcrumb', $resource::$label)

@section('actions')
    @foreach ($resource->indexLinks() as $link)
        <a href="{{ $link['url'] }}" class="a-btn">{{ $link['label'] }}</a>
    @endforeach
    @if ($resource->canCreate())
        <a href="{{ route('admin.'.$resource::$slug.'.create') }}" class="a-btn a-btn-primary">+ Νέο</a>
    @endif
@endsection

@section('content')
    <x-admin.toolbar :filters="$resource->filters()" :search="(bool) $resource->searchable()" />

    <x-admin.table :items="$items">
        <x-slot:head>
            @foreach ($resource->columns() as $column)
                <x-admin.sort-header :column="$column['key']" :label="$column['label']" :sortable="$column['sortable'] ?? false" />
            @endforeach
            <th class="px-4 py-2.5"><span class="sr-only">Ενέργειες</span></th>
        </x-slot:head>

        @foreach ($items as $item)
            @php($editUrl = route('admin.'.$resource::$slug.'.edit', $item->getKey()))
            <tr class="hover:bg-zinc-50">
                @foreach ($resource->columns() as $column)
                    <td class="px-4 py-2.5 align-top {{ $column['class'] ?? '' }}">
                        @php($cell = isset($column['value']) ? $column['value']($item) : data_get($item, $column['key']))
                        @if ($cell instanceof \DateTimeInterface)
                            @php($cell = $cell->format('d/m/Y H:i'))
                        @endif
                        @if (! empty($column['link']))
                            <a href="{{ $editUrl }}" class="font-medium text-zinc-900 hover:text-emerald-700">{{ filled((string) $cell) ? $cell : '—' }}</a>
                        @else
                            {{ $cell ?? '—' }}
                        @endif
                    </td>
                @endforeach
                <td class="px-4 py-2.5 text-right whitespace-nowrap">
                    @foreach ($resource->actions() as $name => $action)
                        @if (! empty($action['inline']) && (! isset($action['when']) || $action['when']($item)))
                            <x-admin.post-button :action="route('admin.'.$resource::$slug.'.action', [$item->getKey(), $name])" :label="$action['label']"
                                                 :style="$action['style'] ?? ''" :confirm="$action['confirm'] ?? null" small />
                        @endif
                    @endforeach
                    <a href="{{ $editUrl }}" class="a-btn a-btn-sm">{{ $resource->canEdit($item) ? 'Επεξεργασία' : 'Προβολή' }}</a>
                </td>
            </tr>
        @endforeach
    </x-admin.table>
@endsection
