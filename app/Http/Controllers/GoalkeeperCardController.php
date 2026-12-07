<?php

namespace App\Http\Controllers;

use App\Models\GoalkeeperProfile;
use App\Support\GoalkeeperCard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Saves the attributes a goalkeeper gives themselves on the player card, and where the card is shown. */
class GoalkeeperCardController extends Controller
{
    public function update(Request $request, GoalkeeperProfile $keeper): RedirectResponse
    {
        Gate::authorize('update', $keeper);
        $data = $request->validate(collect(GoalkeeperCard::WEIGHTS)
            ->map(fn () => ['required', 'integer', 'min:'.GoalkeeperCard::MIN, 'max:'.GoalkeeperCard::MAX])->all());
        $stats = array_map('intval', $data);
        if (array_sum($stats) > GoalkeeperCard::BUDGET) {
            throw ValidationException::withMessages(['budget' => __('Ke shpërndarë më shumë se :max pikë. Ule ndonjë aftësi.', ['max' => GoalkeeperCard::BUDGET])]);
        }
        $keeper->forceFill(['card_stats' => $stats])->save();

        return to_route('dashboard')->with('status', __('Karta u ruajt.'));
    }

    public function search(Request $request, GoalkeeperProfile $keeper): RedirectResponse
    {
        Gate::authorize('update', $keeper);
        $data = $request->validate(['card_in_search' => ['required', 'boolean']]);
        $keeper->forceFill($data)->save();

        return to_route('dashboard');
    }
}
