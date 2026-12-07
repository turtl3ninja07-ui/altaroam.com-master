<?php

namespace App\Http\Controllers\Admin;

use App\Admin\Support\MediaUploader;
use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Models\Page;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Homepage copy blocks (legacy `_altaroam_home_*` meta) for page 2988 (el) and its English translation. */
class HomepageController extends Controller
{
    public const PAGE_ID = 2988;

    /** group => [key => [label, type]] */
    public const BLOCKS = [
        'Hero' => [
            'hero_title' => ['Τίτλος', 'textarea'], 'hero_text' => ['Κείμενο', 'textarea'],
            'hero_primary_label' => ['Κύριο κουμπί: κείμενο', 'text'], 'hero_primary_url' => ['Κύριο κουμπί: URL', 'text'],
            'hero_secondary_label' => ['Δεύτερο κουμπί: κείμενο', 'text'], 'hero_image_id' => ['Εικόνα', 'media'],
        ],
        'Intro' => [
            'intro_kicker' => ['Kicker', 'text'], 'intro_title' => ['Τίτλος', 'text'], 'intro_text' => ['Κείμενο', 'textarea'],
            'intro_button_label' => ['Κουμπί: κείμενο', 'text'], 'intro_button_url' => ['Κουμπί: URL', 'text'],
        ],
        'Διαδρομές' => ['routes_kicker' => ['Kicker', 'text'], 'routes_title' => ['Τίτλος', 'text']],
        'Δράση' => ['action_kicker' => ['Kicker', 'text'], 'action_title' => ['Τίτλος', 'text']],
        'Κοινότητα' => [
            'community_kicker' => ['Kicker', 'text'], 'community_title' => ['Τίτλος', 'text'], 'community_text' => ['Κείμενο', 'textarea'],
            'community_button' => ['Κουμπί', 'text'], 'community_image_id' => ['Εικόνα', 'media'],
        ],
        'Partners' => ['partners_kicker' => ['Kicker', 'text'], 'partners_title' => ['Τίτλος', 'text'], 'partners_text' => ['Κείμενο', 'textarea']],
        'Newsletter' => ['newsletter_title' => ['Τίτλος', 'text'], 'newsletter_text' => ['Κείμενο', 'textarea']],
    ];

    public function edit(): View
    {
        $el = Page::findOrFail(self::PAGE_ID);

        return view('admin.pages.homepage', [
            'blocks' => self::BLOCKS,
            'pages' => ['el' => $el, 'en' => $el->translation('en')],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $keys = collect(self::BLOCKS)->collapse();
        $rules = [];
        foreach (['el', 'en'] as $locale) {
            foreach ($keys as $key => [$label, $type]) {
                $rules["blocks.{$locale}.{$key}"] = $type === 'media' ? ['nullable', 'integer'] : ['nullable', 'string', 'max:2000'];
                if ($type === 'media') {
                    $rules["blocks.{$locale}.{$key}__upload"] = array_merge(['nullable'], MediaUploader::IMAGE_RULES);
                }
            }
        }
        $request->validate($rules);

        $el = Page::findOrFail(self::PAGE_ID);
        $en = $el->translation('en') ?? $this->createEnglish($el);

        foreach (['el' => $el, 'en' => $en] as $locale => $page) {
            $blocks = is_array($page->blocks) ? $page->blocks : [];
            foreach ($keys as $key => [$label, $type]) {
                $value = $request->input("blocks.{$locale}.{$key}");
                if ($type === 'media') {
                    if ($request->hasFile("blocks.{$locale}.{$key}__upload")) {
                        $value = MediaUploader::store($request->file("blocks.{$locale}.{$key}__upload"), $request->user()->id)->id;
                    }
                    $value = filled($value) && Media::whereKey($value)->exists() ? (string) $value : '0';
                }
                $blocks[$key] = (string) ($value ?? '');
            }
            $page->blocks = $blocks;
            $page->save();
        }

        return back()->with('success', 'Τα κείμενα της αρχικής αποθηκεύτηκαν.');
    }

    private function createEnglish(Page $el): Page
    {
        if (! $el->translation_group_id) {
            $el->update(['translation_group_id' => $el->id]);
        }

        return Page::create([
            'title' => $el->title.' - English', 'slug' => 'home-english', 'locale' => 'en',
            'translation_group_id' => $el->translation_group_id, 'status' => 'published',
        ]);
    }
}
