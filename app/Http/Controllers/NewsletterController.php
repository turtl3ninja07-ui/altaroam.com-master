<?php

namespace App\Http\Controllers;

use App\Support\Contact\ContactForms;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NewsletterController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $data = $request->validate(ContactForms::newsletterRules());

        ContactForms::subscribe($data['email'], $data['source'] ?? null);

        return back()->with('newsletter', 'success');
    }
}
