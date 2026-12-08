<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Browser login for /oauth/authorize (Authorization Code + PKCE, see DECISIONS.md 005).
 * Sign-in sends the user back to the intended authorize URL; the first-party admin client skips consent.
 */
class LoginController extends Controller
{
    public function show(): View|RedirectResponse
    {
        return Auth::guard('web')->check() ? redirect()->intended(url('/')) : view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::guard('web')->attempt([...$credentials, 'suspended_at' => null])) {
            Audit::record('sign_in_failed', new: ['email' => $credentials['email']]);

            return back()->withErrors(['email' => 'These credentials do not match our records.'])->onlyInput('email');
        }

        $request->session()->regenerate();
        Audit::record('signed_in', Auth::guard('web')->user());

        return redirect()->intended(url('/'));
    }

    /** Ends the browser session and returns to the admin app's signed-out page. */
    public function destroy(Request $request): RedirectResponse
    {
        if (($user = Auth::guard('web')->user()) !== null) {
            Audit::record('signed_out', $user);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $admin = parse_url((string) config('access.oauth_admin_client.redirect_uri'));

        return redirect(($admin['scheme'] ?? 'http').'://'.($admin['host'] ?? 'localhost').(isset($admin['port']) ? ':'.$admin['port'] : '').'/signed-out');
    }
}
