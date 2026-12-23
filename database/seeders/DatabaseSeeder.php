<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new \LogicException('Local demos only');
        }
        $password = env('DEMO_PASSWORD') ?: (app()->runningUnitTests() ? 'demo-test' : null);
        if (! $password) {
            throw new \LogicException('Set DEMO_PASSWORD');
        }
        DB::transaction(function () use ($password) {
            if (User::where('email', 'agent@example.test')->exists()) {
                return;
            }
            $user = User::create(['name' => 'Avery Stone', 'email' => 'agent@example.test', 'password' => $password]);
            foreach (json_decode(file_get_contents(database_path('demo.json')), true) as $table => $rows) {
                foreach ($rows as $row) {
                    DB::table($table)->insert($row + ['user_id' => $user->id] + ($table === 'tickets' ? ['created_at' => now(), 'updated_at' => now()] : []));
                }
            }
        });
    }
}
