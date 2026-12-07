{{-- EcoSystem JSON blocks: highlights, achievements, projects, timeline (each item + resources/links) --}}
@php
    $defs = [
        'highlights' => ['label' => 'Highlights', 'fields' => ['icon' => 'icon', 'title' => 'text', 'text' => 'textarea']],
        'achievements' => ['label' => 'Achievements («Σημαντικά στοιχεία»)', 'fields' => ['icon' => 'icon', 'title' => 'text', 'text' => 'textarea']],
        'projects' => ['label' => 'Projects («Ενεργά έργα & δράσεις»)', 'fields' => ['title' => 'text', 'type' => 'type', 'status' => 'status', 'text' => 'textarea', 'url' => 'text', 'image_url' => 'text']],
        'timeline' => ['label' => 'Timeline («Διαδρομή στον χρόνο»)', 'fields' => ['year' => 'text', 'title' => 'text', 'text' => 'textarea', 'url' => 'text']],
    ];
@endphp
<div class="space-y-6">
    @foreach ($defs as $block => $def)
        @php
            $items = collect(is_array($model?->{$block}) ? $model->{$block} : [])->map(function ($item) use ($def) {
                $item = (array) $item;
                $item['text'] ??= $item['description'] ?? '';
                $row = [];
                foreach ($def['fields'] as $key => $type) {
                    $row[$key] = (string) ($item[$key] ?? '');
                }
                $row['resources'] = array_values(array_map(fn ($r) => ['icon' => $r['icon'] ?? '🔗', 'title' => $r['title'] ?? '', 'url' => $r['url'] ?? ''], (array) ($item['resources'] ?? [])));
                if (! empty($item['image_id'])) {
                    $row['image_id'] = $item['image_id'];
                }

                return $row;
            })->values()->all();
            $blank = array_map(fn ($t) => match ($t) { 'icon' => '✦', 'type' => 'Other', 'status' => 'Active', default => '' }, $def['fields']) + ['resources' => []];
            $initial = old("blocks.{$block}") ? json_decode(old("blocks.{$block}"), true) : $items;
        @endphp
        <div x-data="repeater(@js($initial), @js($blank))" class="rounded-lg border border-zinc-200 p-3">
            <input type="hidden" name="blocks[{{ $block }}]" :value="JSON.stringify(rows)">
            <div class="mb-2 flex items-center justify-between">
                <h3 class="text-sm font-semibold">{{ $def['label'] }} <span class="text-zinc-400" x-text="'(' + rows.length + ')'"></span></h3>
                <button type="button" class="a-btn a-btn-sm" @click="add()">+ Στοιχείο</button>
            </div>
            <div class="space-y-2">
                <template x-for="(row, i) in rows" :key="i">
                    <div class="rounded-md bg-zinc-50 p-3">
                        <div class="grid gap-2 sm:grid-cols-6">
                            @foreach ($def['fields'] as $key => $type)
                                @switch($type)
                                    @case('icon')
                                        <select class="a-input" x-model="row.{{ $key }}" aria-label="Εικονίδιο">
                                            @foreach ($icons as $icon)<option>{{ $icon }}</option>@endforeach
                                        </select>
                                        @break
                                    @case('type')
                                        <select class="a-input sm:col-span-2" x-model="row.{{ $key }}" aria-label="Τύπος">@foreach ($projectTypes as $t)<option>{{ $t }}</option>@endforeach</select>
                                        @break
                                    @case('status')
                                        <select class="a-input sm:col-span-2" x-model="row.{{ $key }}" aria-label="Κατάσταση">@foreach ($projectStatuses as $t)<option>{{ $t }}</option>@endforeach</select>
                                        @break
                                    @case('textarea')
                                        <textarea class="a-input sm:col-span-6" rows="2" x-model="row.{{ $key }}" placeholder="{{ $key }}"></textarea>
                                        @break
                                    @default
                                        <input class="a-input {{ $key === 'year' ? 'sm:col-span-1' : 'sm:col-span-'.($key === 'title' ? 3 : 3) }}" x-model="row.{{ $key }}" placeholder="{{ $key }}">
                                @endswitch
                            @endforeach
                        </div>
                        <div class="mt-2 space-y-1">
                            <template x-for="(res, j) in row.resources" :key="j">
                                <div class="flex gap-1">
                                    <input class="a-input w-14" x-model="res.icon" aria-label="Icon">
                                    <input class="a-input" x-model="res.title" placeholder="Τίτλος link">
                                    <input class="a-input" x-model="res.url" placeholder="https://…">
                                    <button type="button" class="a-btn a-btn-sm" @click="row.resources.splice(j, 1)">✕</button>
                                </div>
                            </template>
                        </div>
                        <div class="mt-2 flex gap-1">
                            <button type="button" class="a-btn a-btn-sm" @click="row.resources.push({ icon: '🔗', title: '', url: '' })">+ Link</button>
                            <button type="button" class="a-btn a-btn-sm" @click="move(i, -1)">↑</button>
                            <button type="button" class="a-btn a-btn-sm" @click="move(i, 1)">↓</button>
                            <button type="button" class="a-btn a-btn-sm ml-auto text-red-700" @click="remove(i)">Αφαίρεση</button>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    @endforeach
    <p class="a-help">Η αφαίρεση όλων των στοιχείων αδειάζει το block (σε αντίθεση με το legacy).</p>
</div>
