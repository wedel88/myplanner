<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class DemoUsersSeeder extends Seeder
{
    public function run(): void
    {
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
                if (User::where('email', $data['email'])->exists()) {
                    continue;
                }

                $user = new User;

                $user->name = $data['name'];
                $user->email = $data['email'];
                $user->password = Hash::make(Str::random(48));
                $user->email_verified_at = now();

                $user->save();
            }
        });
    }
}
