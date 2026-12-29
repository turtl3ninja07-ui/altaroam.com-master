<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Admin\Resource;
use App\Models\Redirect;
use App\Models\User;
use App\Support\Seo\SeoCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Users: search, role, verified creator flag, delete. Newest registrations first (legacy F). */
class UserResource extends Resource
{
    public static string $model = User::class;

    public static string $slug = 'users';

    public static string $label = 'Χρήστες';

    public static string $singular = 'Χρήστης';

    public const ROLES = ['admin' => 'Administrator', 'editor' => 'Editor', 'contributor' => 'Contributor', 'member' => 'Member'];

    public function query(): Builder
    {
        return User::query()->withCount(['routes as published_routes_count' => fn ($q) => $q->where('status', 'published')]);
    }

    public function searchable(): array
    {
        return ['display_name', 'username', 'email', 'id'];
    }

    public function defaultSort(): array
    {
        return ['created_at', 'desc'];
    }

    public function canCreate(): bool
    {
        return false;
    }

    /** Roles an editor may manage and hand out (staff accounts are admin-only). */
    public const EDITOR_MANAGEABLE = ['contributor', 'member'];

    public function canEdit(?Model $model = null): bool
    {
        // Editors can't touch staff accounts (admins or other editors).
        return auth()->user()?->isAdmin() || ($model && in_array($model->role, self::EDITOR_MANAGEABLE, true));
    }

    public function canDelete(?Model $model = null): bool
    {
        return $this->canEdit($model) && $model && $model->id !== auth()->id();
    }

    public function filters(): array
    {
        return [
            'role' => ['label' => 'Ρόλος', 'options' => self::ROLES],
            'is_verified_creator' => ['label' => 'Verified creator', 'options' => ['1' => 'Ναι', '0' => 'Όχι']],
        ];
    }

    public function columns(): array
    {
        return [
            ['key' => 'display_name', 'label' => 'Όνομα', 'sortable' => true, 'link' => true],
            ['key' => 'username', 'label' => 'Username', 'sortable' => true, 'class' => 'text-zinc-500'],
            ['key' => 'email', 'label' => 'Email', 'sortable' => true],
            ['key' => 'role', 'label' => 'Ρόλος', 'sortable' => true, 'value' => fn ($m) => (self::ROLES[$m->role] ?? $m->role).($m->is_verified_creator ? ' ✓' : '')],
            ['key' => 'published_routes_count', 'label' => 'Routes', 'sortable' => true],
            ['key' => 'created_at', 'label' => 'Εγγραφή', 'sortable' => true],
            ['key' => 'last_login_at', 'label' => 'Τελ. σύνδεση', 'sortable' => true],
        ];
    }

    public function title(Model $model): string
    {
        return (string) $model->display_name;
    }

    public function publicUrl(Model $model): ?string
    {
        return \Route::has('passport') ? route('passport', $model->slug) : null;
    }

    public function fields(?Model $model): array
    {
        $isAdmin = (bool) auth()->user()?->isAdmin();
        $roles = $isAdmin ? self::ROLES : array_intersect_key(self::ROLES, array_flip(self::EDITOR_MANAGEABLE));

        return [
            'Λογαριασμός' => [
                Field::make('display_name', 'Όνομα εμφάνισης')->required()->rules(['max:250'])->half(),
                // Only admins change login emails (a changed email + password reset = account takeover)
                Field::make('email', 'Email', 'email')->required()->half()->disabled(! $isAdmin),
                Field::make('first_name', 'Όνομα')->half()->rules(['max:100']),
                Field::make('last_name', 'Επώνυμο')->half()->rules(['max:100']),
                ...($isAdmin ? [
                    // Virtual: written by saveHandles(), only when they really change
                    Field::make('username', 'Username')->virtual()->half()
                        ->help('Μετά την αλλαγή ο χρήστης συνδέεται με το νέο username ή με το email του. Ενημέρωσέ τον. Χωρίς @ και κενά.'),
                    Field::make('slug', 'Διεύθυνση προφίλ (slug)')->virtual()->half()
                        ->help('altaroam.com/author/… Μικρά λατινικά, αριθμοί και παύλες.'),
                    Field::make('slug_redirect', 'Η παλιά διεύθυνση προφίλ να στέλνει στη νέα', 'checkbox')->virtual()->value(fn () => true)
                        ->help('Μετράει μόνο όταν αλλάζεις τη διεύθυνση. Βγάλ\' το αν η παλιά δεν πρέπει να ανοίγει πια, π.χ. επειδή δείχνει email.'),
                ] : [
                    Field::make('username', 'Username', 'readonly')->value(fn ($m) => $m?->username)->half(),
                    Field::make('slug', 'Slug', 'readonly')->value(fn ($m) => $m?->slug)->half(),
                ]),
            ],
            'Δικαιώματα' => [
                Field::make('role', 'Ρόλος', 'select')->options($roles)->required()->half()
                    ->help('Admin: πλήρης πρόσβαση. Editor: admin panel & έγκριση περιεχομένου. Contributor/Member: μόνο Contributor Hub.'),
                Field::make('is_verified_creator', 'Verified creator', 'checkbox')->half(),
            ],
            'Προφίλ' => [
                Field::make('bio', 'Bio', 'textarea'),
                Field::make('public_email', 'Δημόσιο email', 'email')->half(),
                Field::make('website', 'Website', 'url')->half()->rules(['max:191']),
                Field::make('avatar_media_id', 'Avatar', 'media'),
            ],
        ];
    }

    public function extraRules(Request $request, ?Model $model): array
    {
        if (! $request->user()?->isAdmin()) {
            return ['email' => ['exclude']];
        }

        // Imported usernames and slugs may break these rules: they are only checked when they change
        $changed = fn (string $field) => $request->has($field) && (string) $request->input($field) !== (string) $model?->{$field};

        return [
            'email' => ['required', 'email', 'max:191', Rule::unique('users', 'email')->ignore($model?->getKey())],
            'username' => $changed('username')
                ? ['required', 'string', 'max:60', 'regex:/^[\pL\pN._-]+$/u', Rule::unique('users', 'username')->ignore($model?->getKey())]
                : ['nullable'],
            'slug' => $changed('slug')
                ? ['required', 'string', 'max:50', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('users', 'slug')->ignore($model?->getKey())]
                : ['nullable'],
        ];
    }

    /** New username and profile address (admins only) */
    private function saveHandles(User $user, array $data, Request $request): void
    {
        if (filled($data['username'] ?? null)) {
            $user->username = $data['username'];
        }

        $old = (string) $user->slug;
        $new = (string) ($data['slug'] ?? '');
        if ($new === '' || $new === $old) {
            return;
        }

        $user->slug = $new;
        Redirect::where('from_path', "/author/{$new}")->delete();
        Redirect::where('to_path', "/author/{$old}")->update(['to_path' => "/author/{$new}"]);
        if ($old !== '' && $request->boolean('slug_redirect')) {
            Redirect::updateOrCreate(['from_path' => "/author/{$old}"], ['to_path' => "/author/{$new}", 'status' => 301]);
        }
    }

    public function afterSave(Model $model, Request $request): void
    {
        parent::afterSave($model, $request);
        if ($model->wasChanged(['slug', 'display_name', 'username'])) {
            SeoCache::flush();
        }
    }

    public function fill(Model $model, array $data, Request $request): void
    {
        if ($model->id === $request->user()->id && ($data['role'] ?? $model->role) !== $model->role) {
            throw ValidationException::withMessages(['role' => 'Δεν μπορείς να αλλάξεις τον δικό σου ρόλο.']);
        }
        if (! $request->user()->isAdmin() && (! in_array($data['role'] ?? $model->role, self::EDITOR_MANAGEABLE, true) || ! $this->canEdit($model))) {
            throw ValidationException::withMessages(['role' => 'Μόνο administrators ορίζουν administrators και editors.']);
        }
        parent::fill($model, $data, $request);
        if ($model instanceof User && $request->user()->isAdmin()) {
            $this->saveHandles($model, $data, $request);
        }
    }

    public function details(Model $model): array
    {
        return [
            'ID' => $model->id,
            'Εγγραφή' => $model->created_at?->format('d/m/Y H:i'),
            'Τελ. σύνδεση' => $model->last_login_at?->format('d/m/Y H:i'),
            'Δημοσιευμένες διαδρομές' => $model->published_routes_count ?? $model->routes()->where('status', 'published')->count(),
            'Όλες οι διαδρομές' => $model->routes()->count(),
        ];
    }
}
