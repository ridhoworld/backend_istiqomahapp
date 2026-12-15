<?php

namespace Database\Seeders;

use App\Models\Task;
use App\Models\TaskCompletion;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->warn('Demo seeder dilewati di environment production.');
            return;
        }

        $user = User::firstOrCreate(
            ['email' => 'demo@istiqomah.app'],
            [
                'name' => 'Pengguna Istiqomah',
                'password' => 'password123',
                'timezone' => 'Asia/Jakarta',
            ]
        );

        if ($user->tasks()->count() > 0) {
            return;
        }

        $today = Carbon::now('Asia/Jakarta')->startOfDay();
        $startDate = $today->copy()->subDays(14);

        $sampleTasks = [
            ['title' => 'Sholat Tahajud', 'description' => 'Minimal 2 rakaat + witir sebelum subuh'],
            ['title' => 'Tilawah Al-Quran', 'description' => 'Minimal 1 halaman per hari'],
            ['title' => 'Dzikir Pagi & Petang', 'description' => 'Membaca dzikir Al-Ma\'tsurat'],
            ['title' => 'Olahraga 20 Menit', 'description' => 'Jalan cepat, stretching, atau workout ringan'],
            ['title' => 'Belajar / Membaca Buku', 'description' => 'Minimal 30 menit materi pengembangan diri'],
        ];

        foreach ($sampleTasks as $index => $item) {
            $task = Task::forceCreate([
                'user_id' => $user->id,
                'title' => $item['title'],
                'description' => $item['description'],
                'is_active' => true,
                'sort_order' => $index + 1,
                'created_at' => $startDate->copy(),
                'updated_at' => $startDate->copy(),
            ]);

            // Seed some realistic completion history over the past 14 days
            for ($d = 1; $d <= 14; $d++) {
                if (($d + $index) % 3 !== 0) {
                    $date = $today->copy()->subDays($d);
                    TaskCompletion::create([
                        'task_id' => $task->id,
                        'user_id' => $user->id,
                        'task_title' => $task->title,
                        'completed_date' => $date->toDateString(),
                        'completed_at' => $date->copy()->setTime(7 + $index, 15),
                    ]);
                }
            }
        }
    }
}
