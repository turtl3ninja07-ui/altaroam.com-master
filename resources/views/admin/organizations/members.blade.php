{{-- Organization members: role + status per user; add / remove --}}
@php
    $rows = old('member_rows', $model?->members->map(fn ($u) => ['user_id' => $u->id, 'role' => $u->pivot->role, 'status' => $u->pivot->status, 'joined' => optional($u->pivot->joined_at)->format('d/m/Y')])->values()->all() ?? []);
    $userMap = $users->mapWithKeys(fn ($u) => [$u->id => $u->display_name.' · '.$u->email]);
@endphp
<input type="hidden" name="members_present" value="1">
<div x-data="{ rows: @js($rows), users: @js($userMap), pick: '', q: '' }" class="space-y-3">
    @unless ($model)
        <p class="text-sm text-zinc-500">Μπορείς να προσθέσεις μέλη και πριν την πρώτη αποθήκευση.</p>
    @endunless
    <div class="overflow-x-auto rounded-md border border-zinc-200">
        <table class="min-w-full text-sm">
            <thead class="bg-zinc-50 text-left text-xs text-zinc-500 uppercase"><tr><th class="px-3 py-2">Χρήστης</th><th class="px-3 py-2">Ρόλος</th><th class="px-3 py-2">Κατάσταση</th><th class="px-3 py-2">Από</th><th></th></tr></thead>
            <tbody class="divide-y divide-zinc-100">
                <template x-for="(row, i) in rows" :key="row.user_id">
                    <tr>
                        <td class="px-3 py-1.5"><input type="hidden" :name="`member_rows[${i}][user_id]`" :value="row.user_id"><span x-text="users[row.user_id] ?? ('#' + row.user_id)"></span></td>
                        <td class="px-3 py-1.5">
                            <select class="a-input py-1" :name="`member_rows[${i}][role]`" x-model="row.role">
                                @foreach ($roles as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                            </select>
                        </td>
                        <td class="px-3 py-1.5">
                            <select class="a-input py-1" :name="`member_rows[${i}][status]`" x-model="row.status">
                                @foreach ($statuses as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                            </select>
                        </td>
                        <td class="px-3 py-1.5 text-xs text-zinc-500" x-text="row.joined ?? 'νέο'"></td>
                        <td class="px-3 py-1.5 text-right"><button type="button" class="a-btn a-btn-sm text-red-700" @click="rows.splice(i, 1)">Αφαίρεση</button></td>
                    </tr>
                </template>
            </tbody>
        </table>
        <p x-show="!rows.length" class="px-3 py-4 text-center text-sm text-zinc-500">Δεν υπάρχουν μέλη.</p>
    </div>
    <div class="flex flex-wrap gap-2">
        <input type="search" x-model="q" placeholder="Αναζήτηση χρήστη…" class="a-input max-w-xs">
        <select x-model="pick" class="a-input max-w-sm">
            <option value="">— Επιλογή χρήστη —</option>
            <template x-for="(label, id) in users" :key="id">
                <option :value="id" x-text="label" x-show="!q || label.toLowerCase().includes(q.toLowerCase())" :disabled="rows.some(r => r.user_id == id)"></option>
            </template>
        </select>
        <button type="button" class="a-btn" @click="if (pick) { rows.push({ user_id: Number(pick), role: 'member', status: 'approved', joined: null }); pick = '' }">+ Μέλος</button>
    </div>
</div>
