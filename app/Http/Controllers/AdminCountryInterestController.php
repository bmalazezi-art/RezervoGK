<?php

namespace App\Http\Controllers;

use App\Models\CountryInterestRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Which countries and cities people are asking for, so the admin knows where to open next. */
class AdminCountryInterestController extends Controller
{
    public function index(): Response
    {
        $groups = CountryInterestRequest::query()
            ->select('country', 'city')
            ->selectRaw("SUM(CASE WHEN role = 'goalkeeper' THEN 1 ELSE 0 END) as goalkeepers")
            ->selectRaw("SUM(CASE WHEN role = 'organizer' THEN 1 ELSE 0 END) as organizers")
            ->selectRaw('SUM(CASE WHEN contact IS NOT NULL THEN 1 ELSE 0 END) as contacts')
            ->selectRaw('MAX(created_at) as last_at')
            ->groupBy('country', 'city')
            ->orderByRaw('COUNT(*) DESC')->orderBy('country')->orderBy('city')
            ->limit(200)->get();

        return Inertia::render('AdminCountryInterest', [
            'total' => CountryInterestRequest::count(),
            'countries' => CountryInterestRequest::query()->select('country', DB::raw('COUNT(*) as total'))
                ->groupBy('country')->orderByDesc('total')->limit(30)->get()
                ->map(fn ($row) => ['country' => $row->country, 'total' => (int) $row->total]),
            'groups' => $groups->map(fn ($row) => [
                'country' => $row->country, 'city' => $row->city,
                'goalkeepers' => (int) $row->goalkeepers, 'organizers' => (int) $row->organizers,
                'contacts' => (int) $row->contacts, 'lastAt' => $row->last_at ? (string) $row->last_at : null,
            ]),
            'recent' => CountryInterestRequest::query()->latest()->limit(100)->get()->map(fn (CountryInterestRequest $item) => [
                'id' => $item->id, 'country' => $item->country, 'city' => $item->city, 'role' => $item->role,
                'contact' => $item->contact, 'createdAt' => $item->created_at->toIso8601String(),
            ]),
        ]);
    }

    public function destroy(CountryInterestRequest $interest): RedirectResponse
    {
        $interest->delete();

        return back()->with('status', __('Kërkesa u fshi.'));
    }
}
