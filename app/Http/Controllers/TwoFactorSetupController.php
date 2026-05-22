<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\RecoveryCode;

class TwoFactorSetupController extends Controller
{
    public function show(Request $request, TwoFactorAuthenticationProvider $provider): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->two_factor_confirmed_at !== null) {
            return redirect()->route('dashboard');
        }

        // Generate a secret + recovery codes if the user has not started enrollment yet.
        if (empty($user->two_factor_secret)) {
            $user->forceFill([
                'two_factor_secret' => Crypt::encrypt($provider->generateSecretKey()),
                'two_factor_recovery_codes' => Crypt::encrypt(json_encode(
                    collect(range(1, 8))->map(fn () => RecoveryCode::generate())->all()
                )),
            ])->save();
        }

        $secret = Crypt::decrypt($user->two_factor_secret);
        $recoveryCodes = json_decode(Crypt::decrypt($user->two_factor_recovery_codes), true);

        $otpauthUrl = sprintf(
            'otpauth://totp/%s:%s?secret=%s&issuer=%s',
            rawurlencode(config('app.name')),
            rawurlencode($user->email),
            $secret,
            rawurlencode(config('app.name')),
        );

        return view('auth.two-factor-setup', [
            'secret' => $secret,
            'otpauthUrl' => $otpauthUrl,
            'recoveryCodes' => $recoveryCodes,
        ]);
    }

    public function confirm(Request $request, TwoFactorAuthenticationProvider $provider): RedirectResponse
    {
        $user = $request->user();

        $validator = Validator::make($request->all(), [
            'code' => ['required', 'string'],
        ]);

        if ($validator->fails() || empty($user->two_factor_secret)) {
            return back()->withErrors(['code' => 'A code is required.']);
        }

        $secret = Crypt::decrypt($user->two_factor_secret);

        if (! $provider->verify($secret, $request->input('code'))) {
            return back()->withErrors(['code' => 'The code is invalid.']);
        }

        $user->forceFill([
            'two_factor_confirmed_at' => now(),
        ])->save();

        return redirect()->route('dashboard');
    }
}
