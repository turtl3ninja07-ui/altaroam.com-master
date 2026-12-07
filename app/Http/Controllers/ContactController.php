<?php

namespace App\Http\Controllers;

use App\Support\Contact\ContactForms;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ContactController extends Controller
{
    public function show(): View
    {
        return view('pages.contact');
    }

    public function store(Request $request): RedirectResponse
    {
        // Honeypot: bots fill the hidden "website" field
        if (filled($request->input('website'))) {
            return back()->with('contact', 'sent');
        }

        ContactForms::contact($request->validate(ContactForms::contactRules()), $request->ip());

        return back()->with('contact', 'sent');
    }
}
