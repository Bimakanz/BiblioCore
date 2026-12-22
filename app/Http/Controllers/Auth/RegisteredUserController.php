<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Account\LibrarySyncService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    public function __construct(
        protected LibrarySyncService $syncService
    ) {}

    /**
     * Display the registration view.
     */
    public function create(): View
    {
        return view('auth.register');
    }

    /**
     * Handle an incoming registration request (username + password only, with
     * automatic import of the guest's browser history and favorites).
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'username' => trim((string) $request->input('username', '')),
        ]);

        $validated = $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:24', 'alpha_dash', 'unique:' . User::class . ',username'],
            'password' => ['required', 'confirmed', Rules\Password::min(6)],
            'library_snapshot' => ['nullable', 'string', 'max:524288'],
        ], [
            'username.required' => 'Username is required.',
            'username.min' => 'Username must be at least 3 characters.',
            'username.max' => 'Username may not be greater than 24 characters.',
            'username.alpha_dash' => 'Username may only contain letters, numbers, underscores, and dashes.',
            'username.unique' => 'This username is already taken. Try another one.',
            'password.required' => 'Password is required.',
            'password.confirmed' => 'Password confirmation does not match.',
            'password.min' => 'Password must be at least 6 characters.',
        ]);

        $user = DB::transaction(function () use ($validated) {
            $user = new User([
                'name' => $validated['username'],
                'username' => $validated['username'],
                'email' => null,
                'password' => Hash::make($validated['password']),
            ]);
            $user->role = 'member';
            $user->save();

            $this->syncService->importSnapshot($user, $validated['library_snapshot'] ?? null);

            return $user;
        });

        event(new Registered($user));

        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect()->intended(route('manga.index'));
    }
}
