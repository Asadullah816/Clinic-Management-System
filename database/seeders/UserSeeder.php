<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $users = [
            ['name' => 'Dr. Badshah Afsar (Admin)', 'email' => 'afsardentalhospital@gmail.com',        'role' => 'admin'],
        ];

        foreach ($users as $userData) {
            User::updateOrCreate(
                ['email' => $userData['email']],          // match on email
                [
                    'name' => $userData['name'],
                    'role' => $userData['role'],
                    'password' => '@Afsar15501',             // hashed automatically by the model cast
                ]
            );
        }
    }
}
