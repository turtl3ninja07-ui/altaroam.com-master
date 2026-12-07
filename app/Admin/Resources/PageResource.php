<?php

namespace App\Admin\Resources;

use App\Admin\Field;
use App\Admin\Resource;
use App\Models\Page;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

/** Static pages (legal pages body, about, …). Homepage copy blocks have their own screen. */
class PageResource extends Resource
{
    public static string $model = Page::class;

    public static string $slug = 'pages';

    public static string $label = 'Σελίδες';

    public static string $singular = 'Σελίδα';

    private const PUBLIC_ROUTES = [
        'home' => 'home', 'about' => 'about', 'contact' => 'contact', 'privacy-policy-2' => 'privacy',
        'terms' => 'terms', 'diadromes' => 'routes.index', 'katafigia' => 'refuges.index', 'tips' => 'guides.index',
        'draseis' => 'actions.index', 'register' => 'register',
    ];

    public function searchable(): array
    {
        return ['title', 'slug'];
    }

    public function defaultSort(): array
    {
        return ['title', 'asc'];
    }

    public function filters(): array
    {
        return [
            'status' => ['label' => 'Κατάσταση', 'options' => static::statusOptions()],
            'locale' => ['label' => 'Γλώσσα', 'options' => ['el' => 'Ελληνικά', 'en' => 'English']],
        ];
    }

    public function indexLinks(): array
    {
        return [['label' => 'Κείμενα αρχικής', 'url' => route('admin.homepage.edit')]];
    }

    public function columns(): array
    {
        return [
            ['key' => 'title', 'label' => 'Τίτλος', 'sortable' => true, 'link' => true],
            ['key' => 'slug', 'label' => 'Slug', 'sortable' => true, 'class' => 'text-zinc-500'],
            ['key' => 'locale', 'label' => 'Γλώσσα', 'sortable' => true],
            ['key' => 'status', 'label' => 'Κατάσταση', 'sortable' => true, 'value' => fn ($m) => static::badge($m->status)],
            ['key' => 'updated_at', 'label' => 'Ενημέρωση', 'sortable' => true],
        ];
    }

    public function fields(?Model $model): array
    {
        $isHome = $model && in_array((int) $model->id, [2988, 3604], true);
        // Only the legal pages render their body on the public site (PageController::legal);
        // the other bodies are legacy page-builder HTML, kept as raw source.
        $legal = fn ($q) => $q->whereIn('slug', ['privacy-policy-2', 'terms'])->orWhereIn('id', [948, 3218]);
        $isLegal = ! $model || in_array($model->slug, ['privacy-policy-2', 'terms'], true) || in_array((int) $model->id, [948, 3218], true)
            || ($model->translation_group_id && Page::where('translation_group_id', $model->translation_group_id)->where($legal)->exists());

        return [
            'Σελίδα' => array_values(array_filter([
                Field::make('title', 'Τίτλος')->required(),
                Field::make('slug', 'Slug')->required()->half(),
                Field::make('locale', 'Γλώσσα', 'select')->options(['el' => 'Ελληνικά', 'en' => 'English'])->required()->third(),
                Field::make('status', 'Κατάσταση', 'select')->options(static::statusOptions())->required()->third(),
                $isHome ? Field::make('home_link', 'Κείμενα αρχικής', 'view')->view('admin.pages.home-link') : null,
                Field::make('body', $isLegal ? 'Περιεχόμενο' : 'Περιεχόμενο (HTML)', 'html')->rows(18)->editor((bool) $isLegal)->sanitize((bool) $isLegal)
                    ->help($isLegal ? 'Το κείμενο της νομικής σελίδας (Όροι, Απόρρητο).' : 'Δεν εμφανίζεται στο site (μόνο οι νομικές σελίδες Όροι/Απόρρητο χρησιμοποιούν αυτό το πεδίο). Τα σχόλια <!-- wp:… --> αγνοούνται.'),
            ])),
            'SEO' => [
                Field::make('seo_title', 'SEO τίτλος'),
                Field::make('seo_description', 'SEO περιγραφή')->rules(['max:255']),
                Field::make('og_image_media_id', 'OG εικόνα', 'media'),
            ],
        ];
    }

    public function extraRules(Request $request, ?Model $model): array
    {
        return ['slug' => ['required', 'string', 'max:200', Rule::unique('pages', 'slug')->where('locale', $request->input('locale', 'el'))->ignore($model?->getKey())]];
    }

    public function publicUrl(Model $model): ?string
    {
        $name = self::PUBLIC_ROUTES[$model->slug] ?? null;
        if ($model->locale === 'en' && $model->translation_group_id) {
            $name = 'en.home';
        }

        return $name && Route::has($name) ? route($name) : null;
    }
}
