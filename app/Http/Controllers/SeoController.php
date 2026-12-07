<?php

namespace App\Http\Controllers;

use App\Support\Seo\Llms;
use App\Support\Seo\Robots;
use App\Support\Seo\Sitemap;
use Illuminate\Http\Response;

/** robots.txt, sitemaps and llms.txt; registered outside the web group (routes/seo.php), so the site gate doesn't apply. */
class SeoController extends Controller
{
    public function robots(): Response
    {
        return $this->text(Robots::txt());
    }

    public function sitemapIndex(): Response
    {
        return $this->xml(Sitemap::index());
    }

    public function sitemap(string $type): Response
    {
        $xml = Sitemap::type($type);
        abort_if($xml === null, 404);

        return $this->xml($xml);
    }

    public function llms(): Response
    {
        return $this->text(Llms::summary());
    }

    public function llmsFull(): Response
    {
        return $this->text(Llms::full());
    }

    private function text(string $body): Response
    {
        return response($body, 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    private function xml(string $body): Response
    {
        return response($body, 200, ['Content-Type' => 'application/xml; charset=utf-8', 'Cache-Control' => 'public, max-age=3600']);
    }
}
