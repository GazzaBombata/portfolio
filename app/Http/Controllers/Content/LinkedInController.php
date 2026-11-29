<?php

namespace App\Http\Controllers\Content;

use App\Content\LinkedIn;
use App\Filament\Pages\ContentProfilePage;
use App\Http\Controllers\Controller;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/**
 * Il collegamento OAuth con LinkedIn.
 *
 * Lo «state» casuale in sessione è ciò che impedisce a un link costruito da
 * altri di collegare al pannello un account LinkedIn che non è il proprio.
 */
class LinkedInController extends Controller
{
    public function connect(Request $request, LinkedIn $linkedIn): RedirectResponse
    {
        abort_unless(LinkedIn::configured(), 404);

        $state = Str::random(40);
        $request->session()->put('linkedin_state', $state);

        return redirect()->away($linkedIn->authorizeUrl(route('content.linkedin.callback'), $state));
    }

    public function callback(Request $request, LinkedIn $linkedIn): RedirectResponse
    {
        $atteso = $request->session()->pull('linkedin_state');

        if (blank($atteso) || ! hash_equals($atteso, (string) $request->query('state'))) {
            abort(403, 'Richiesta di collegamento non valida.');
        }

        if ($request->filled('error')) {
            Notification::make()->warning()->title('Collegamento annullato')->body((string) $request->query('error_description'))->send();

            return redirect(ContentProfilePage::getUrl());
        }

        try {
            $account = $linkedIn->connect((string) $request->query('code'), route('content.linkedin.callback'));
            Notification::make()->success()->title("LinkedIn collegato come {$account->name}")->send();
        } catch (Throwable $e) {
            Notification::make()->danger()->title('Collegamento non riuscito')->body($e->getMessage())->persistent()->send();
        }

        return redirect(ContentProfilePage::getUrl());
    }
}
