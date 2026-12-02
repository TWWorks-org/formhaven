<?php

namespace App\Http\Controllers;

use App\Actions\StartForm;
use App\Mail\ClaimActivationLink;
use App\Models\FormClaim;
use App\Models\User;
use App\Support\AccountMail;
use App\Support\MailBudget;
use App\Support\Mode;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** /claim/{token}: the site owner switches on a form an agent reserved. */
class ClaimController extends Controller
{
    public function show(Request $request, string $token)
    {
        if (! $claim = $this->find($token)) {
            return $this->expired();
        }

        if ($claim->isClaimed()) {
            return $this->alreadyClaimed($request, $claim);
        }

        // A guest who registers, logs in or uses Google comes straight back here, and so does an
        // account that still has to confirm its address: the link in that email returns here.
        if (! $request->user()?->hasVerifiedEmail()) {
            redirect()->setIntendedUrl($request->fullUrl());
        }

        return view('claim', ['claim' => $claim, 'token' => $token]);
    }

    public function store(Request $request, string $token, StartForm $start)
    {
        if (! $claim = $this->find($token)) {
            return $this->expired();
        }

        if ($claim->isClaimed()) {
            return $this->alreadyClaimed($request, $claim);
        }

        try {
            $form = $start->claim($claim, $request->user());
        } catch (ValidationException $e) {
            return back()->withErrors(['claim' => collect($e->errors())->flatten()->first()]);
        }

        return redirect()->route('forms.show', $form)->with('status', 'Your form is active. Messages sent to it are stored and emailed to you.');
    }

    public function sendLink(Request $request, string $token)
    {
        if (! $claim = $this->find($token)) {
            return $this->expired();
        }

        if ($claim->isClaimed()) {
            return $this->alreadyClaimed($request, $claim);
        }

        $validator = Validator::make(
            ['email' => is_string($request->input('email')) ? Str::lower(trim($request->input('email'))) : $request->input('email')] + $request->only('terms'),
            ['email' => ['required', 'string', 'lowercase', 'email', 'max:255']] + (Mode::hosted() ? ['terms' => ['accepted']] : []),
            ['terms.accepted' => 'Tick the box to accept the terms before you activate.'],
        );

        if ($validator->fails()) {
            return redirect()->route('claim.show', $token)->withErrors($validator)->withInput();
        }

        $email = $validator->validated()['email'];
        $existingUser = User::where('email', $email)->first();

        if (! Mode::registrationOpen() && ! $existingUser) {
            return redirect()->route('claim.show', $token)->withInput()->withErrors(['email' => Mode::registrationClosedMessage()]);
        }

        $pool = $existingUser ? $existingUser->accountMailPool() : MailBudget::SIGNUP;

        if ($refused = AccountMail::allow('claim', $email, $pool)) {
            return redirect()->route('claim.show', $token)->withInput()->withErrors(['email' => $refused]);
        }

        if (! MailBudget::tryTake($pool)) {
            return redirect()->route('claim.show', $token)->withInput()->withErrors(['email' => 'FormHaven has sent all the account emails it can today. Try again tomorrow, or write to '.config('legal.email').'.']);
        }

        $url = URL::temporarySignedRoute('claim.magic', now()->addMinutes(ClaimActivationLink::MINUTES), [
            'token' => $token,
            'email' => $email,
        ]);

        Mail::to($email)->send(new ClaimActivationLink($claim, $url));

        return redirect()->route('claim.show', $token)->with('claim_email_sent', $email);
    }

    public function magic(Request $request, string $token, StartForm $start)
    {
        if (! URL::hasValidSignature($request)) {
            return response()->view('claim', ['claim' => null, 'token' => $this->find($token) ? $token : null, 'magicExpired' => true], 403);
        }

        if (! $claim = $this->find($token)) {
            return $this->expired();
        }

        if ($claim->isClaimed()) {
            return $this->alreadyClaimed($request, $claim);
        }

        $email = Str::lower(trim((string) $request->query('email')));

        if ($email === '') {
            return response()->view('claim', ['claim' => null, 'token' => $token, 'magicExpired' => true], 403);
        }

        if ($request->isMethod('get')) {
            return view('claim', [
                'claim' => $claim,
                'token' => $token,
                'magicConfirm' => true,
                'magicEmail' => $email,
                'magicAction' => $request->fullUrl(),
            ]);
        }

        $user = User::where('email', $email)->first();

        if ($user && ! $user->hasVerifiedEmail()) {
            // Someone registered this address without proving they own it, and its real owner
            // has just opened the signed email link. Drop everything that sign-up could still use.
            $user->forceFill([
                'password' => Str::random(64),
                'has_password' => false,
                'remember_token' => null,
                'email_verified_at' => now(),
                'terms_accepted_at' => $user->terms_accepted_at ?? (Mode::hosted() ? now() : null),
            ])->save();
            $user->tokens()->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
        } elseif (! $user) {
            if (! Mode::registrationOpen()) {
                return redirect()->route('claim.show', $token)->withErrors(['email' => Mode::registrationClosedMessage()]);
            }

            $user = User::create([
                'name' => Str::before($email, '@'),
                'email' => $email,
                'password' => Str::random(64),
            ]);
            $user->forceFill([
                'email_verified_at' => now(),
                'terms_accepted_at' => Mode::hosted() ? now() : null,
                'has_password' => false,
            ])->save();
            event(new Registered($user));
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        try {
            $form = $start->claim($claim, $user);
        } catch (ValidationException $e) {
            return redirect()->route('claim.show', $token)->withErrors(['claim' => collect($e->errors())->flatten()->first()]);
        }

        return redirect()->route('forms.show', $form)->with('status', 'Your form is active. Messages sent to it are stored and emailed to you.');
    }

    private function find(string $token): ?FormClaim
    {
        $claim = FormClaim::findByClaimToken($token);

        return $claim && ! $claim->isExpired() ? $claim : null;
    }

    private function expired()
    {
        return response()->view('claim', ['claim' => null, 'token' => null, 'expired' => true], 404);
    }

    private function alreadyClaimed(Request $request, FormClaim $claim)
    {
        $form = $claim->user_id && $request->user()?->id === $claim->user_id
            ? $request->user()->forms()->where('public_id', $claim->public_id)->first()
            : null;

        if ($form && ! $request->user()->hasVerifiedEmail()) {
            return response()->view('claim', ['claim' => $claim, 'token' => null, 'activated' => true]);
        }

        return $form
            ? redirect()->route('forms.show', $form)
            : response()->view('claim', ['claim' => $claim, 'token' => null, 'taken' => true]);
    }
}
