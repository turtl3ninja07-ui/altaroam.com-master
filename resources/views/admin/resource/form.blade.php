@extends('admin.layouts.app')

@php
    $isNew = ! $model;
    $title = $isNew ? 'Νέο: '.$resource::$singular : $resource->title($model);
    $translatable = $resource->translatableFields($model);
    $editable = $isNew ? $resource->canCreate() : $resource->canEdit($model);
@endphp

@section('title', $title)
@section('heading', $title)
@section('breadcrumb')
    <a href="{{ route('admin.'.$resource::$slug.'.index') }}" class="hover:text-zinc-900">{{ $resource::$label }}</a> / {{ $isNew ? 'Νέο' : '#'.$model->getKey() }}
@endsection

@section('actions')
    @if (! $isNew && ($url = $resource->publicUrl($model)))
        <a href="{{ $url }}" target="_blank" class="a-btn">Προβολή ↗</a>
    @endif
@endsection

@section('content')
<div class="grid gap-6 lg:grid-cols-[1fr_18rem]">
    <form id="resource-form" method="POST" enctype="multipart/form-data"
          action="{{ $isNew ? route('admin.'.$resource::$slug.'.store') : route('admin.'.$resource::$slug.'.update', $model->getKey()) }}"
          class="min-w-0 space-y-6" x-data="{ tab: @js($errors->has('tr.*') ? 'en' : 'el') }">
        @csrf
        @unless ($isNew) @method('PUT') @endunless

        @if ($translatable)
            <x-admin.translation-tabs />
        @endif

        <div x-show="tab === 'el'" class="space-y-6">
            @if ($resource->formView)
                @include($resource->formView, ['model' => $model, 'resource' => $resource, 'sections' => $sections])
            @else
                @foreach ($sections as $section => $fields)
                    <x-admin.card :title="is_string($section) ? $section : null">
                        <div class="grid grid-cols-6 gap-4">
                            @foreach ($fields as $field)
                                <x-admin.field :field="$field" :value="$resource->formValue($field, $model)" :model="$model" />
                            @endforeach
                        </div>
                    </x-admin.card>
                @endforeach
            @endif
        </div>

        @if ($translatable)
            <div x-show="tab === 'en'" x-cloak class="space-y-6">
                <x-admin.card title="English translation" description="Κενά πεδία εμφανίζουν το ελληνικό κείμενο στο /en/.">
                    <div class="grid grid-cols-6 gap-4">
                        @foreach ($translatable as $field)
                            @php($enField = (clone $field)->help(filled($greek = $model?->getAttribute($field->name)) ? 'EL: '.\Illuminate\Support\Str::limit(strip_tags((string) $greek), 140) : null))
                            <x-admin.field :field="$enField" locale="en" :value="$model?->translationFor('en', $field->name)" :model="$model" />
                        @endforeach
                    </div>
                </x-admin.card>
            </div>
        @endif
    </form>

    <aside class="space-y-4">
        <div class="a-card space-y-3 p-4 lg:sticky lg:top-20">
            @if ($editable)
                <button type="submit" form="resource-form" class="a-btn a-btn-primary w-full">{{ $isNew ? 'Δημιουργία' : 'Αποθήκευση' }}</button>
            @endif
            @if (! $isNew && $resource->asideView)
                @include($resource->asideView, ['model' => $model, 'resource' => $resource])
            @endif
            @unless ($isNew)
                @foreach ($resource->actions() as $name => $action)
                    @if (empty($action['hidden']) && (! isset($action['when']) || $action['when']($model)))
                        <x-admin.post-button :action="route('admin.'.$resource::$slug.'.action', [$model->getKey(), $name])" :label="$action['label']"
                                             :style="'w-full '.($action['style'] ?? '')" :confirm="$action['confirm'] ?? null" />
                    @endif
                @endforeach
                @if ($details = $resource->details($model))
                    <dl class="space-y-1.5 border-t border-zinc-100 pt-3 text-xs">
                        @foreach ($details as $label => $value)
                            <div class="flex justify-between gap-2"><dt class="text-zinc-500">{{ $label }}</dt><dd class="text-right font-medium break-all">{{ $value ?? '—' }}</dd></div>
                        @endforeach
                    </dl>
                @endif
                @if ($resource->canDelete($model))
                    <div class="border-t border-zinc-100 pt-3">
                        <x-admin.delete-button :action="route('admin.'.$resource::$slug.'.destroy', $model->getKey())" />
                    </div>
                @endif
            @endunless
        </div>
        @stack('aside')
    </aside>
</div>
@endsection
