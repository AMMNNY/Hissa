<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $data = Validator::make([
            'name' => config('admin.name'),
            'email' => config('admin.email'),
            'password' => config('admin.password'),
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string', 'min:12'],
        ])->validate();

        if (strlen($data['password']) > 72 || str_contains($data['password'], "\0")) {
            throw new RuntimeException('ADMIN_PASSWORD must be at most 72 bytes and contain no null characters.');
        }

        $email = Str::lower($data['email']);
        $existingUser = User::where('email', $email)->first();

        if ($existingUser) {
            // A rerun must not promote an existing account or overwrite a password.
            if ($existingUser->role !== 'admin') {
                throw new RuntimeException('ADMIN_EMAIL is already used by a non-admin account.');
            }

            return;
        }

        $admin = new User(['name' => $data['name'], 'email' => $email, 'password' => $data['password']]);
        $admin->role = 'admin';
        $admin->status = 'active';
        $admin->save();
    }
}
