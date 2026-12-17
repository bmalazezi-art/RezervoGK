<?php

namespace App\Http\Controllers;

use App\Models\GoalkeeperProfile;
use App\Models\SponsorAd;
use App\Models\SponsorEnquiry;
use App\Support\GoalkeeperPricing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** "Reklamo biznesin tënd": what a business can book, and the form to ask for an offer. */
class AdvertiseController extends Controller
{
    public function show(): Response
    {
        $title = __('Reklamo biznesin tënd').' | Gjej portier';
        $description = __('Shfaqe fushën, dyqanin ose shërbimin tënd te njerëzit që po organizojnë një ndeshje. Zgjidh hapësirën dhe qytetin, dhe kërko ofertë.');

        return Inertia::render('Advertise', [
            // Counted live, so the page never promises an audience that is not there.
            'facts' => [
                'keepers' => GoalkeeperProfile::publiclyVisible()->count(),
                'cities' => count(GoalkeeperPricing::cities()),
                'countries' => count(GoalkeeperPricing::countries()),
            ],
            'shareTitle' => $title, 'shareDescription' => $description,
        ])->withViewData(['shareTitle' => $title, 'shareDescription' => $description]);
    }

    public function store(Request $request): RedirectResponse
    {
        // Bots fill every field; people never see this one.
        if (filled($request->input('website'))) {
            return back();
        }

        $data = $request->validate([
            'business' => ['required', 'string', 'min:2', 'max:100'],
            'contact' => ['required', 'string', 'min:5', 'max:120'],
            'city' => ['nullable', 'string', 'max:80'],
            'placement' => ['required', Rule::in([...SponsorAd::PLACEMENTS, 'pitch'])],
            'offer' => ['nullable', 'string', 'max:80'],
            'message' => ['nullable', 'string', 'max:600'],
            'consent' => ['required', 'accepted'],
        ], [
            'business.required' => __('Shkruaj emrin e biznesit.'),
            'contact.required' => __('Shkruaj email-in ose numrin e WhatsApp-it, që të të përgjigjemi.'),
            'consent.required' => __('Që të të përgjigjemi, duhet të pranosh që ta ruajmë kontaktin.'),
            'consent.accepted' => __('Që të të përgjigjemi, duhet të pranosh që ta ruajmë kontaktin.'),
        ]);

        $clean = fn (?string $value) => filled($value) ? Str::squish($value) : null;
        SponsorEnquiry::create([
            'business' => $clean($data['business']),
            'contact' => $clean($data['contact']),
            'contact_consent_at' => now(),
            'city' => $clean($data['city'] ?? null),
            'placement' => $data['placement'],
            'offer' => $clean($data['offer'] ?? null),
            'message' => filled($data['message'] ?? null) ? trim($data['message']) : null,
            'locale' => App::getLocale(),
        ]);

        return back();
    }
}
