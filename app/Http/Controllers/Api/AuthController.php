<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\BcryptPassword;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    /**
     * Registriert einen Benutzer, ohne automatisch ein Token auszustellen.
     */
    public function register(Request $request)
    {
        // Einheitliche Schreibweise für E-Mail-Adressen sicherstellen.
        $request->merge([
            'email' => is_string($request->email)
                ? strtolower(trim($request->email))
                : $request->email,
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => [
                'bail',
                'required',
                'string',
                'min:6',
                'confirmed',
                new BcryptPassword,
            ],
        ]);

        // Passwörter ausschließlich als sicheren Hash speichern.
        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
        ]);

        return response()->json([
            'message' => 'Registrierung erfolgreich.',
            'user' => $user,
        ], 201);
    }

    /**
     * Prüft die Zugangsdaten und erstellt ein zeitlich begrenztes Token.
     */
    public function login(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|string|email|max:255',
            'password' => [
                'bail',
                'required',
                'string',
                new BcryptPassword,
            ],
        ]);

        $email = strtolower(trim($validated['email']));

        // Anmeldung und Zugangsdatenänderung müssen dieselbe
        // Benutzerdatensatz-Sperre verwenden.
        $result = DB::transaction(function () use ($email, $validated) {
            $user = User::whereRaw('LOWER(email) = ?', [$email])
                ->lockForUpdate()
                ->first();

            // Einheitliche Fehlermeldung für unbekannte Benutzer
            // und falsche Passwörter verwenden.
            if (
                ! $user || ! Hash::check(
                    $validated['password'],
                    $user->password
                )
            ) {
                throw ValidationException::withMessages([
                    'email' => ['Die Anmeldedaten sind falsch.'],
                ]);
            }

            // Bestehende Passwort-Hashes bei Bedarf modernisieren.
            if (Hash::needsRehash($user->password)) {
                $user->password = Hash::make($validated['password']);
                $user->save();
            }

            // Ungültige Konfiguration darf keine unbegrenzten
            // oder sofort abgelaufenen Tokens erzeugen.
            $expiration = (int) config('sanctum.expiration');

            abort_if(
                $expiration <= 0,
                503,
                'Die Token-Gültigkeit ist nicht korrekt konfiguriert.'
            );

            $expiresAt = now()->addMinutes($expiration);

            // Token noch innerhalb der Transaktion erstellen,
            // damit ein Passwortwechsel es zuverlässig widerrufen kann.
            $token = $user->createToken(
                'myplanner-app',
                ['*'],
                $expiresAt
            );

            return [
                'access_token' => $token->plainTextToken,
                'token_type' => 'Bearer',
                'expires_at' => $expiresAt->toISOString(),
                'user' => $user,
            ];
        });

        return response()->json($result);
    }

    /**
     * Widerruft ausschließlich das Token der aktuellen Anmeldung.
     */
    public function logout(Request $request)
    {
        $token = $request->user()->currentAccessToken();

        // Andere Geräte und bestehende Anmeldungen bleiben erhalten.
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json([
            'message' => 'Erfolgreich abgemeldet',
        ]);
    }
}
