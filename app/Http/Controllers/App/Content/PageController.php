<?php

namespace App\Http\Controllers\App\Content;

use App\Http\Controllers\Controller;
use App\Support\Legal;
use Illuminate\Http\JsonResponse;

/**
 * Static pages: about, terms of use, privacy policy.
 *
 * @tags Pages
 */
class PageController extends Controller
{
    public const PAGES = ['about', 'terms', 'privacy'];

    /**
     * A static page in the requested language.
     *
     * `format` is `structured` (the designed texts as on the website, with the licence
     * placeholders filled in: `content` keeps the website's sections, cards and lists) or
     * `html` (a body edited by the editors replaces the default legal text).
     *
     * @unauthenticated
     */
    public function __invoke(string $page): JsonResponse
    {
        if ($page === 'about') {
            $content = __('pages.about');

            return response()->json(['data' => [
                'page' => 'about',
                'format' => 'structured',
                'title' => $content['meta_title'],
                'content' => $content,
                'url' => lroute('about'),
            ]]);
        }

        $url = lroute($page === 'terms' ? 'terms' : 'privacy');
        $contact = [
            'email' => config('altaroam.legal.email'),
            'operator' => config('altaroam.legal.operator') ?: null,
            'contact_url' => lroute('contact'),
        ];

        if ($custom = Legal::custom($page)) {
            return response()->json(['data' => [
                'page' => $page,
                'format' => 'html',
                'title' => (string) $custom['page']->title,
                'html' => trim($custom['html']),
                'contact' => $contact,
                'url' => $url,
            ]]);
        }

        $content = Legal::text($page);

        return response()->json(['data' => [
            'page' => $page,
            'format' => 'structured',
            'title' => $content['meta_title'],
            'content' => $content,
            'updated' => __('legal.updated'),
            'contact' => $contact,
            'url' => $url,
        ]]);
    }
}
