<?php

namespace App\Http\Controllers;

use App\Enums\Locale;
use App\Http\Middleware\SetLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class LanguagePreferenceController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'locale' => ['required', Rule::enum(Locale::class)],
        ]);

        if ($user = $request->user()) {
            $user->locale = Locale::from($validated['locale']);
            $user->save();
        }

        Cookie::queue(Cookie::forever(SetLocale::COOKIE, $validated['locale']));
        Inertia::clearHistory();

        return back(303, fallback: route('home'));
    }
}
