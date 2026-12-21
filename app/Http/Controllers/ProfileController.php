<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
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
    public function update(Request $request)
    {
        $user = $request->user();

        // Validierung der Eingaben
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email,'.$user->id,
            'current_password' => 'nullable|required_with:password',
            'password' => 'nullable|string|min:6',
        ]);

        // Name und E-Mail aktualisieren
        $user->name = $request->name;
        $user->email = $request->email;

        // Passwort-Änderung prüfen, falls ein neues übergeben wurde
        if ($request->filled('password')) {
            if (! Hash::check($request->current_password, $user->password)) {
                return response()->json([
                    'message' => 'Das aktuelle Passwort ist nicht korrekt.',
                ], 422);
            }

            $user->password = Hash::make($request->password);
        }

        $user->save();

        return response()->json([
            'message' => 'Profil erfolgreich aktualisiert!',
            'user' => $user,
        ], 200);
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
