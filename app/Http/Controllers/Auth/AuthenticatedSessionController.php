<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Auth/Login');
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'email' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $login = trim($input['email']);
        $password = $input['password'];
        $remember = $request->boolean('remember');

        $isEmail = filter_var($login, FILTER_VALIDATE_EMAIL);

        $attempted = false;
        if ($isEmail) {
            $attempted = Auth::attempt(['email' => strtolower($login), 'password' => $password, 'activo' => true], $remember);
        } else {
            $attempted = Auth::attempt(['username' => strtolower($login), 'password' => $password, 'activo' => true], $remember)
                || Auth::attempt(['email' => strtolower($login), 'password' => $password, 'activo' => true], $remember)
                || Auth::attempt(['name' => $login, 'password' => $password, 'activo' => true], $remember);
        }

        if (! $attempted) {
            $inactiveUser = User::query()
                ->where(function ($q) use ($login): void {
                    $q->where('email', strtolower($login))
                        ->orWhere('username', strtolower($login));
                })
                ->where('activo', false)
                ->first();

            if ($inactiveUser && Hash::check($password, $inactiveUser->password)) {
                throw ValidationException::withMessages([
                    'email' => 'Su cuenta se encuentra desactivada. Contacte con un administrador.',
                ]);
            }

            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        $request->session()->regenerate();

        /** @var User $user */
        $user = Auth::user();
        $user->update(['ultimo_acceso_at' => now()]);

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
