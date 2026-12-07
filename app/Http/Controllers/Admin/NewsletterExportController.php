<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NewsletterSubscriber;
use App\Services\Imports\Csv;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class NewsletterExportController extends Controller
{
    public function __invoke(Request $request): StreamedResponse
    {
        $query = NewsletterSubscriber::query()
            ->when($request->filled('q'), fn ($q) => $q->where('email', 'like', '%'.$request->q.'%'))
            ->when($request->query('state') === 'active', fn ($q) => $q->whereNull('unsubscribed_at'))
            ->when($request->query('state') === 'unsubscribed', fn ($q) => $q->whereNotNull('unsubscribed_at'))
            ->orderBy('id');

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
            fputcsv($out, ['email', 'source', 'subscribed_at', 'unsubscribed_at']);
            $query->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $row) {
                    fputcsv($out, array_map(fn ($v) => Csv::escapeCell($v), [$row->email, $row->source, $row->subscribed_at?->toDateTimeString(), $row->unsubscribed_at?->toDateTimeString()]));
                }
            });
            fclose($out);
        }, 'altaroam-newsletter-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
