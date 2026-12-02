<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Patient; // IMPORTANT: Added this line so the controller knows what a Patient is
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): View
    {
        return view('auth.register');
    }

    /**
     * Handle an incoming registration request.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name'      => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'mi'        => ['nullable', 'string', 'max:2'],
            'email'     => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'birthdate' => ['required', 'date'],
            'sex'       => ['required', 'string'],
            'contact'   => ['required', 'string', 'max:20'],
            'address'   => ['required', 'string', 'max:500'],
            'password'  => ['required', 'confirmed', Rules\Password::defaults()],
            'terms'     => ['accepted'],
        ]);

        $user = DB::transaction(function () use ($request) {
            $user = User::create([
                'name'     => $request->name,
                'surname'  => $request->last_name,
                'mi'       => $request->mi,
                'email'    => $request->email,
                'birthdate'=> $request->birthdate,
                'sex'      => $request->sex,
                'contact'  => $request->contact,
                'address'  => $request->address,
                'password' => Hash::make($request->password),
                'role'     => 'patient',
                'status'   => 'active',
            ]);

            Patient::create([
                'user_id'        => $user->id,
                'first_name'     => $request->name,
                'last_name'      => $request->last_name,
                'mi'             => $request->mi,
                'birth_date'     => $request->birthdate,
                'gender'         => $request->sex,
                'contact_number' => $request->contact,
                'address'        => $request->address,
            ]);

            return $user;
        });

        event(new Registered($user));

        return redirect()->route('login')->with('status', 'Registration successful. Sign in, then follow the email verification prompt to access patient features.');
    }
}