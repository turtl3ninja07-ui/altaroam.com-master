<?php

namespace App\Http\Controllers\Admin;

use App\Admin\Support\Greeklish;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\OrganizationCategory;
use App\Models\OrganizationType;
use App\Services\Ai\AiClient;
use App\Services\Ai\AiException;
use App\Services\Ai\EcosystemBuilder;
use App\Support\Dashboard\OrganizationForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * AI EcoSystem Page Builder (spec C): 1 Website → 2 Review → 3 Draft.
 * Crawl + AI run synchronously (up to ~150 s); nothing is published.
 */
class AiEcosystemController extends Controller
{
    /** Scalar AI keys that map 1:1 to organization columns. */
    private const COLUMNS = [
        'subtitle', 'location', 'since', 'mission', 'vision', 'website_url', 'facebook_url', 'instagram_url',
        'youtube_url', 'linkedin_url', 'email', 'main_cta_label', 'main_cta_url',
        'volunteer_title', 'volunteer_text', 'volunteer_button', 'volunteer_url',
    ];

    public function index(Request $request, AiClient $ai, EcosystemBuilder $builder): View
    {
        $scan = $request->query('step') === 'review' ? $builder->evidence($request->user()->id) : null;

        return view('admin.ai.ecosystem', [
            'ai' => $ai,
            'scan' => $scan,
            'fields' => EcosystemBuilder::FIELDS,
            'arrayFields' => EcosystemBuilder::ARRAY_FIELDS,
            'textareas' => EcosystemBuilder::TEXTAREA_FIELDS,
        ]);
    }

    public function scan(Request $request, AiClient $ai, EcosystemBuilder $builder): RedirectResponse
    {
        $data = $request->validate(['url' => ['required', 'url:http,https', 'max:500']], [], ['url' => 'Website']);
        if (! $ai->isConfigured()) {
            return back()->withInput()->with('error', 'Δεν έχει οριστεί API key (OPENAI_API_KEY ή GEMINI_API_KEY στο .env).');
        }

        @set_time_limit(240);
        try {
            $builder->scan($data['url'], $request->user()->id);
        } catch (AiException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.ai.ecosystem', ['step' => 'review'])->with('success', 'Η ανάλυση ολοκληρώθηκε. Έλεγξε τα πεδία.');
    }

    public function create(Request $request, EcosystemBuilder $builder): RedirectResponse
    {
        $request->validate([
            'include' => ['nullable', 'array'],
            'value' => ['nullable', 'array'],
            'value.*' => ['nullable', 'string', 'max:100000'],
        ]);
        $include = array_flip((array) $request->input('include', []));
        $values = collect((array) $request->input('value', []))
            ->filter(fn ($v, $key) => isset($include[$key]) && filled($v))
            ->map(fn ($v) => trim((string) $v));

        if (blank($values->get('title'))) {
            return back()->withInput()->with('error', 'Το όνομα του φορέα είναι υποχρεωτικό.');
        }

        $duplicate = Organization::where('title', $values['title'])->first();

        $organization = DB::transaction(function () use ($values, $request, $builder) {
            $org = new Organization;
            $org->title = $values['title'];
            $org->slug = Greeklish::unique($values['title'], 'organizations');
            $org->profile_slug = $org->slug;
            $org->status = 'draft';
            $org->dashboard_status = 'draft';
            $org->connected_mode = 'auto';
            $org->body = $values->get('about') ? '<p>'.nl2br(e($values['about'])).'</p>' : null;
            $org->owner_user_id = null;
            foreach (self::COLUMNS as $column) {
                if ($values->has($column)) {
                    $org->{$column} = in_array($column, ['mission', 'vision', 'volunteer_text'], true) ? '<p>'.nl2br(e($values[$column])).'</p>' : mb_substr($values[$column], 0, 500);
                }
            }
            if ($values->has('focus_keywords')) {
                $org->focus_keywords = array_values(array_filter(array_map('trim', explode(',', $values['focus_keywords']))));
            }
            foreach (['projects', 'timeline', 'achievements'] as $block) {
                if ($values->has($block)) {
                    $org->{$block} = OrganizationForm::block($block, $values[$block]);
                }
            }
            $evidence = $builder->evidence($request->user()->id);
            $org->ai_import = [
                'created_at' => now()->toIso8601String(),
                'source' => $values->get('website_url') ?? ($evidence['website'] ?? null),
                'pages' => $evidence['pages'] ?? [],
                'suggested_logo_url' => $values->get('logo_url'),
                'suggested_hero_url' => $values->get('hero_url'),
                'evidence' => $evidence['profile'] ?? null,
            ];
            $org->save();

            if ($values->has('profile_type') && ($type = OrganizationType::where('slug', $values['profile_type'])->first())) {
                $org->types()->sync([$type->id]);
            }
            if ($values->has('category') && ($category = OrganizationCategory::where('slug', $values['category'])->first())) {
                $org->categories()->sync([$category->id]);
            }

            return $org;
        });

        return redirect()->route('admin.organizations.edit', $organization->id)
            ->with('success', 'Το EcoSystem draft δημιουργήθηκε. Έλεγξε και δημοσίευσε όταν είναι έτοιμο.')
            ->with('warning', $duplicate ? "Υπάρχει ήδη φορέας με το ίδιο όνομα (#{$duplicate->id})." : null);
    }
}
