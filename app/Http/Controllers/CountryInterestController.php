<?php

namespace App\Http\Controllers;

use App\Models\CountryInterestRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Public form: "Your country is not here? Tell us where you are." */
class CountryInterestController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        // Bots fill every field; people never see this one.
        if (filled($request->input('website'))) {
            return back();
        }

        $data = $request->validate([
            'country' => ['required', 'string', 'min:2', 'max:60'],
            'city' => ['required', 'string', 'min:2', 'max:80'],
            'role' => ['required', Rule::in(CountryInterestRequest::ROLES)],
            'contact' => ['required', 'string', 'min:5', 'max:120'],
            'consent' => ['required', 'accepted'],
        ], [
            'contact.required' => __('Shkruaj email-in ose numrin e WhatsApp-it, që të të njoftojmë kur të hapet.'),
            'consent.required' => __('Që të të njoftojmë, duhet të pranosh që ta ruajmë kontaktin.'),
            'consent.accepted' => __('Që të të njoftojmë, duhet të pranosh që ta ruajmë kontaktin.'),
        ]);

        $clean = fn (string $value) => Str::ucfirst(Str::squish($value));
        $contact = Str::squish($data['contact']);

        CountryInterestRequest::create([
            'country' => $clean($data['country']),
            'city' => $clean($data['city']),
            'role' => $data['role'],
            'contact' => $contact,
            'contact_consent_at' => now(),
            'locale' => App::getLocale(),
        ]);

        return back();
    }
}
