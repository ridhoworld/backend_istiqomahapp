<?php

namespace App\Services;

use App\Models\AiConversation;
use App\Models\Task;
use App\Models\TaskCompletion;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AiService
{
    public function __construct(private readonly ChecklistService $checklistService)
    {
    }

    /**
     * Build a concise context summary of the user's tasks, today's progress, and 7-day consistency.
     */
    public function buildUserContext(User $user): array
    {
        $today = $this->checklistService->userToday($user);
        $from = $today->copy()->subDays(6);

        $tasks = Task::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        $completions = TaskCompletion::query()
            ->where('user_id', $user->id)
            ->whereDate('completed_date', '>=', $from->toDateString())
            ->whereDate('completed_date', '<=', $today->toDateString())
            ->get()
            ->groupBy('task_id');

        $todayStr = $today->toDateString();
        $todayDone = 0;
        $taskSummaries = [];

        foreach ($tasks as $task) {
            $dates = $completions->get($task->id, collect())
                ->map(fn (TaskCompletion $c) => $c->completed_date->format('Y-m-d'))
                ->unique()
                ->values()
                ->all();

            $doneToday = in_array($todayStr, $dates, true);
            if ($doneToday) {
                $todayDone++;
            }

            $streaks = $this->checklistService->calculateStreaks($dates, $from, $today, $today);

            $taskSummaries[] = [
                'title' => $task->title,
                'done_today' => $doneToday,
                'done_last_7_days' => count($dates),
                'current_streak' => $streaks['current_streak'],
            ];
        }

        return [
            'user_name' => $user->name,
            'today' => $todayStr,
            'today_done' => $todayDone,
            'today_total' => $tasks->count(),
            'tasks' => $taskSummaries,
        ];
    }

    public function generateReply(User $user, AiConversation $conversation, string $userMessage): string
    {
        $context = $this->buildUserContext($user);
        $apiKey = config('services.ai.api_key');

        if (!empty($apiKey)) {
            try {
                $reply = $this->callExternalLlm($apiKey, $context, $conversation, $userMessage);
                if ($reply !== null) {
                    return $reply;
                }
            } catch (\Throwable $e) {
                Log::warning('AI external call failed, falling back to local coach.', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $this->localCoachReply($context, $userMessage);
    }

    private function callExternalLlm(
        string $apiKey,
        array $context,
        AiConversation $conversation,
        string $userMessage
    ): ?string {
        $provider = config('services.ai.provider', 'gemini');
        $model = config('services.ai.model', 'gemini-2.5-flash');

        $systemPrompt = "Kamu adalah Asisten AI aplikasi Istiqomah (pelacak kebiasaan & ibadah harian). "
            . "Jawablah dalam bahasa Indonesia yang hangat, ringkas, dan praktis. "
            . "Data pengguna saat ini: " . json_encode($context, JSON_UNESCAPED_UNICODE);

        $history = $conversation->messages()
            ->latest('id')
            ->limit(10)
            ->get()
            ->reverse()
            ->values();

        if ($provider === 'openai') {
            $baseUrl = rtrim((string) config('services.ai.base_url', 'https://api.openai.com/v1'), '/');
            $messages = [['role' => 'system', 'content' => $systemPrompt]];
            foreach ($history as $msg) {
                $messages[] = ['role' => $msg->role, 'content' => $msg->content];
            }
            $messages[] = ['role' => 'user', 'content' => $userMessage];

            $res = Http::withToken($apiKey)
                ->timeout(25)
                ->post("{$baseUrl}/chat/completions", [
                    'model' => $model,
                    'messages' => $messages,
                ]);

            if ($res->successful()) {
                return $res->json('choices.0.message.content');
            }
            return null;
        }

        // Default: Google Gemini REST API
        $contents = [];
        foreach ($history as $msg) {
            $contents[] = [
                'role' => $msg->role === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => $msg->content]],
            ];
        }
        $contents[] = [
            'role' => 'user',
            'parts' => [['text' => $userMessage]],
        ];

        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";
        $res = Http::timeout(25)->post($url, [
            'systemInstruction' => ['parts' => [['text' => $systemPrompt]]],
            'contents' => $contents,
        ]);

        if ($res->successful()) {
            return $res->json('candidates.0.content.parts.0.text');
        }

        return null;
    }

    private function localCoachReply(array $context, string $userMessage): string
    {
        $name = $context['user_name'];
        $done = $context['today_done'];
        $total = $context['today_total'];
        $tasks = $context['tasks'];
        $lower = mb_strtolower($userMessage);

        if ($total === 0) {
            return "Halo {$name}! Saat ini kamu belum memiliki task aktif. "
                . "Mulailah dengan 2–3 kebiasaan kecil yang mudah dijaga setiap hari (misalnya Tilawah 1 halaman atau Dzikir Pagi), "
                . "lalu tambahkan di tab Task.";
        }

        $pending = array_values(array_filter($tasks, fn ($t) => !$t['done_today']));
        $topStreak = null;
        $lowestTask = null;
        foreach ($tasks as $t) {
            if ($topStreak === null || $t['current_streak'] > $topStreak['current_streak']) {
                $topStreak = $t;
            }
            if ($lowestTask === null || $t['done_last_7_days'] < $lowestTask['done_last_7_days']) {
                $lowestTask = $t;
            }
        }

        if (str_contains($lower, 'evaluasi') || str_contains($lower, 'progres') || str_contains($lower, 'minggu')) {
            $lines = ["Ringkasan progres 7 hari terakhir untuk {$name}:"];
            $lines[] = "• Hari ini: {$done} dari {$total} task selesai.";
            if ($topStreak && $topStreak['current_streak'] > 0) {
                $lines[] = "• Streak terbaik saat ini: \"{$topStreak['title']}\" ({$topStreak['current_streak']} hari berturut-turut).";
            }
            if ($lowestTask) {
                $lines[] = "• Perlu perhatian: \"{$lowestTask['title']}\" ({$lowestTask['done_last_7_days']}/7 hari). Coba perkecil targetnya agar lebih mudah konsisten.";
            }
            return implode("\n", $lines);
        }

        if (str_contains($lower, 'streak') || str_contains($lower, 'konsisten') || str_contains($lower, 'malas')) {
            return "Tips menjaga istiqomah untuk {$name}:\n"
                . "1. Terapkan aturan 'jangan putus 2 hari berturut-turut'.\n"
                . "2. Perkecil target saat sedang lelah (misalnya cukup 2 menit daripada tidak sama sekali).\n"
                . "3. Kaitkan kebiasaan baru dengan rutinitas yang sudah ada (misal setelah sholat wajib).";
        }

        if (str_contains($lower, 'saran') || str_contains($lower, 'baru') || str_contains($lower, 'jadwal')) {
            return "Rekomendasi kebiasaan harian yang seimbang:\n"
                . "• Pagi: Dzikir Pagi & minum air putih\n"
                . "• Siang/Sore: Jalan kaki / olahraga ringan 15 menit\n"
                . "• Malam: Tilawah Al-Quran 1 halaman & evaluasi checklist sebelum tidur.";
        }

        $pendingNames = array_map(fn ($t) => $t['title'], array_slice($pending, 0, 3));
        if (count($pendingNames) > 0) {
            return "Hari ini {$done} dari {$total} task sudah selesai. "
                . "Yang masih menunggu: " . implode(', ', $pendingNames) . ".\n\n"
                . "Kamu bisa tanya saya tentang \"evaluasi minggu ini\", \"tips jaga streak\", atau \"saran kebiasaan baru\".";
        }

        return "MasyaAllah {$name}, semua {$total} task hari ini sudah selesai! "
            . "Pertahankan ritmenya besok agar streak terus bertambah.";
    }
}

