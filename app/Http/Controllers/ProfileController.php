<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Rules\BcryptPassword;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ProfileController extends Controller
{
    // Gibt die Daten für /api/me zurück
    public function show(Request $request)
    {
        return response()->json($request->user());
    }

    // Aktualisiert Profil-Daten (Name, E-Mail, Passwort)
    /**
     * Aktualisiert Profildaten und schützt Änderungen der Zugangsdaten.
     */
    public function update(Request $request)
    {
        $user = $request->user();

        // E-Mail-Adressen einheitlich speichern und vergleichen.
        $request->merge([
            'email' => is_string($request->email)
                ? strtolower(trim($request->email))
                : $request->email,
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'current_password' => [
                'bail',
                'nullable',
                'string',
                new BcryptPassword,
            ],
            'password' => [
                'bail',
                'nullable',
                'string',
                'min:6',
                'confirmed',
                new BcryptPassword,
            ],
        ]);

        // Profiländerung und Token-Widerruf müssen gemeinsam
        // erfolgreich sein oder vollständig zurückgerollt werden.
        $reauthenticationRequired = DB::transaction(
            function () use ($user, $validated) {
                $user = User::whereKey($user->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $emailChanged = strtolower($user->email)
                    !== $validated['email'];

                $passwordChanged = isset($validated['password'])
                    && $validated['password'] !== '';

                // Einfache Namensänderungen benötigen kein Passwort.
                // Änderungen der Zugangsdaten dagegen schon.
                if ($emailChanged || $passwordChanged) {
                    $currentPassword = $validated['current_password'] ?? '';

                    if (
                        $currentPassword === ''
                        || ! Hash::check($currentPassword, $user->password)
                    ) {
                        throw ValidationException::withMessages([
                            'current_password' => [
                                'Das aktuelle Passwort ist nicht korrekt.',
                            ],
                        ]);
                    }
                }

                $user->name = $validated['name'];
                $user->email = $validated['email'];

                // Eine geänderte E-Mail-Adresse gilt nicht mehr als bestätigt.
                if ($emailChanged) {
                    $user->email_verified_at = null;
                }

                if ($passwordChanged) {
                    $user->password = Hash::make(
                        $validated['password']
                    );
                }

                $user->save();

                // Bei geänderten Zugangsdaten alle bisherigen
                // Anmeldungen einschließlich anderer Geräte widerrufen.
                if ($emailChanged || $passwordChanged) {
                    $user->tokens()->delete();

                    return true;
                }

                return false;
            }
        );

        return response()->json([
            'message' => 'Profil erfolgreich aktualisiert!',
            'user' => $user->fresh(),
            'reauthentication_required' => $reauthenticationRequired,
        ]);
    }

    public function updateAvatar(Request $request)
    {
        $request->validate([
            'avatar' => [
                'required',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:2048',
                'dimensions:max_width=4096,max_height=4096',
            ],
        ]);

        $user = $request->user();
        $oldAvatar = $user->avatar;

        $disk = Storage::disk('avatars');

        $path = $request->file('avatar')->store(
            'avatars',
            'avatars'
        );

        if ($path === false) {
            throw new RuntimeException(
                'Profilbild konnte nicht gespeichert werden.'
            );
        }

        try {
            $user->avatar = $path;
            $user->save();
        } catch (Throwable $exception) {
            $disk->delete($path);

            throw $exception;
        }

        if (
            is_string($oldAvatar)
            && $oldAvatar !== $path
            && preg_match(
                '/\Aavatars\/[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp)\z/i',
                $oldAvatar
            )
        ) {
            $disk->delete($oldAvatar);
        }

        return response()->json([
            'message' => 'Avatar erfolgreich aktualisiert',
            'avatar' => $path,
        ]);
    }

    public function showAvatar(string $filename)
    {
        $path = 'avatars/'.$filename;

        abort_unless(
            User::where('avatar', $path)->exists(),
            404
        );

        $disk = Storage::disk('avatars');

        abort_unless($disk->exists($path), 404);

        $mimeType = $disk->mimeType($path);

        abort_unless(in_array($mimeType, [
            'image/jpeg',
            'image/png',
            'image/webp',
        ], true), 404);

        return response($disk->get($path), 200, [
            'Content-Type' => $mimeType,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
