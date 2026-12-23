<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class DemoUsersSeeder extends Seeder
{
    // Öffentlich bekanntes Passwort ausschließlich für Demo-Konten.
    private const DEMO_PASSWORD = 'MyPlannerTest2026!';

    /**
     * Erstellt die Demo-Benutzer für lokale Entwicklungs-
     * und Testumgebungen.
     */
    public function run(): void
    {
        // Demo-Konten dürfen niemals produktiv erstellt werden.
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException(
                'Demo data is only allowed in local and testing environments.'
            );
        }

        $users = [
            [
                'name' => 'Alex Morgan',
                'email' => 'alex@myplanner.example',
            ],
            [
                'name' => 'Sarah Weber',
                'email' => 'sarah@myplanner.example',
            ],
            [
                'name' => 'Daniel Fischer',
                'email' => 'daniel@myplanner.example',
            ],
            [
                'name' => 'Laura Hoffmann',
                'email' => 'laura@myplanner.example',
            ],
            [
                'name' => 'Michael Becker',
                'email' => 'michael@myplanner.example',
            ],
            [
                'name' => 'Julia Wagner',
                'email' => 'julia@myplanner.example',
            ],
            [
                'name' => 'Thomas Klein',
                'email' => 'thomas@myplanner.example',
            ],
        ];

        DB::transaction(function () use ($users): void {
            foreach ($users as $data) {
                // Bestehende Konten und deren Zugangsdaten nicht überschreiben.
                if (User::where('email', $data['email'])->exists()) {
                    continue;
                }

                $user = new User;

                $user->name = $data['name'];
                $user->email = $data['email'];

                // Gemeinsames Demo-Passwort für jedes Konto separat hashen.
                $user->password = Hash::make(self::DEMO_PASSWORD);

                $user->email_verified_at = now();

                $user->save();
            }
        });
    }
}
