<?php

namespace App\Services;

use App\Models\Task;
use App\Models\TaskCompletion;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

class ChecklistService
{
    public function userTimezone(User $user): string
    {
        return $user->timezone ?: 'Asia/Jakarta';
    }

    public function userToday(User $user): Carbon
    {
        return Carbon::now($this->userTimezone($user))->startOfDay();
    }

    public function parseUserDate(User $user, ?string $date): Carbon
    {
        $tz = $this->userTimezone($user);
        if (!$date) {
            return $this->userToday($user);
        }

        return Carbon::createFromFormat('Y-m-d', $date, $tz)->startOfDay();
    }

    /**
     * Check if a date is within the allowed 7-day edit window (today and up to 7 days back).
     */
    public function isDateEditable(User $user, Carbon $date): bool
    {
        $today = $this->userToday($user);
        $earliest = $today->copy()->subDays(7);

        return $date->betweenIncluded($earliest, $today);
    }

    /**
     * Get tasks applicable for a specific date in the user's timezone.
     *
     * @return Collection<int, Task>
     */
    public function tasksForDate(User $user, Carbon $date, bool $onlyActive = true): Collection
    {
        $tz = $this->userTimezone($user);
        $endOfDateUtc = $date->copy()->endOfDay()->setTimezone('UTC');

        $query = Task::query()
            ->where('user_id', $user->id)
            ->where('created_at', '<=', $endOfDateUtc)
            ->orderBy('sort_order')
            ->orderBy('id');

        if ($onlyActive) {
            $query->where('is_active', true);
            return $query->get();
        }

        // For history: include soft-deleted tasks if they existed on $date
        $tasks = $query->withTrashed()->get();

        $completedTaskIds = TaskCompletion::query()
            ->where('user_id', $user->id)
            ->whereDate('completed_date', $date->toDateString())
            ->pluck('task_id')
            ->all();

        return $tasks->filter(function (Task $task) use ($date, $tz, $completedTaskIds) {
            if (in_array($task->id, $completedTaskIds, true)) {
                return true;
            }
            if ($task->deleted_at !== null) {
                $deletedDate = $task->deleted_at->copy()->setTimezone($tz)->startOfDay();
                if ($deletedDate->lt($date)) {
                    return false;
                }
            }
            return $task->is_active;
        })->values();
    }

    /**
     * Calculate current and longest streaks from a set of completed Y-m-d dates.
     *
     * @param  array<int, string>  $allCompletedDates
     * @return array{current_streak: int, longest_streak: int}
     */
    public function calculateStreaks(array $allCompletedDates, Carbon $from, Carbon $to, Carbon $today): array
    {
        $dateSet = array_flip($allCompletedDates);

        // Current streak: count backwards from min($to, $today)
        $anchor = $to->lt($today) ? $to->copy() : $today->copy();
        if ($anchor->equalTo($today) && !isset($dateSet[$anchor->toDateString()])) {
            // If today is not yet completed, allow streak to continue from yesterday
            $anchor->subDay();
        }

        $currentStreak = 0;
        $cursor = $anchor->copy();
        while (isset($dateSet[$cursor->toDateString()])) {
            $currentStreak++;
            $cursor->subDay();
        }

        // Longest streak within [$from, $to]
        $longestStreak = 0;
        $running = 0;
        $period = CarbonPeriod::create($from, $to);
        foreach ($period as $day) {
            if (isset($dateSet[$day->toDateString()])) {
                $running++;
                if ($running > $longestStreak) {
                    $longestStreak = $running;
                }
            } else {
                $running = 0;
            }
        }

        return [
            'current_streak' => $currentStreak,
            'longest_streak' => $longestStreak,
        ];
    }
}

