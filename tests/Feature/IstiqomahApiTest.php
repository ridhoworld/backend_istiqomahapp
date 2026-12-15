<?php

namespace Tests\Feature;

use App\Models\Task;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IstiqomahApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_login_change_password_and_logout(): void
    {
        $register = $this->postJson('/api/register', [
            'name' => 'Ahmad',
            'email' => 'ahmad@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'timezone' => 'Asia/Jakarta',
        ]);

        $register->assertCreated()
            ->assertJsonStructure(['user' => ['id', 'name', 'email', 'timezone'], 'token']);

        $login = $this->postJson('/api/login', [
            'email' => 'ahmad@example.com',
            'password' => 'password123',
        ]);

        $login->assertOk()->assertJsonStructure(['token']);
        $token = $login->json('token');

        $this->withToken($token)
            ->putJson('/api/user/password', [
                'current_password' => 'password123',
                'password' => 'newpassword123',
                'password_confirmation' => 'newpassword123',
            ])
            ->assertOk();

        $this->withToken($token)
            ->postJson('/api/logout')
            ->assertOk();

        $this->postJson('/api/login', [
            'email' => 'ahmad@example.com',
            'password' => 'newpassword123',
        ])->assertOk();
    }

    public function test_task_crud_toggle_active_reorder_and_soft_delete(): void
    {
        $user = User::factory()->create(['timezone' => 'Asia/Jakarta']);
        $token = $user->createToken('test')->plainTextToken;

        $t1 = $this->withToken($token)->postJson('/api/tasks', [
            'title' => 'Sholat Tahajud',
            'description' => '2 rakaat + witir',
        ])->assertCreated()->json('task');

        $t2 = $this->withToken($token)->postJson('/api/tasks', [
            'title' => 'Tilawah Quran',
        ])->assertCreated()->json('task');

        $this->withToken($token)->putJson("/api/tasks/{$t1['id']}", [
            'title' => 'Sholat Tahajud & Witir',
            'description' => 'Setiap malam',
        ])->assertOk()->assertJsonPath('task.title', 'Sholat Tahajud & Witir');

        $this->withToken($token)->patchJson("/api/tasks/{$t2['id']}/toggle-active")
            ->assertOk()
            ->assertJsonPath('task.is_active', false);

        $this->withToken($token)->patchJson('/api/tasks/reorder', [
            'order' => [$t2['id'], $t1['id']],
        ])->assertOk()->assertJsonPath('tasks.0.id', $t2['id']);

        $this->withToken($token)->deleteJson("/api/tasks/{$t1['id']}")
            ->assertOk();

        $this->assertSoftDeleted('tasks', ['id' => $t1['id']]);
    }

    public function test_checklist_completion_uncheck_and_7_day_window(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, 'Asia/Jakarta'));

        $user = User::factory()->create([
            'timezone' => 'Asia/Jakarta',
            'created_at' => Carbon::create(2026, 12, 1, 0, 0, 0, 'Asia/Jakarta'),
        ]);
        $token = $user->createToken('test')->plainTextToken;

        $task = Task::forceCreate([
            'user_id' => $user->id,
            'title' => 'Dzikir Pagi',
            'is_active' => true,
            'sort_order' => 1,
            'created_at' => Carbon::create(2026, 12, 1, 0, 0, 0, 'Asia/Jakarta'),
            'updated_at' => Carbon::create(2026, 12, 1, 0, 0, 0, 'Asia/Jakarta'),
        ]);

        // Complete today
        $this->withToken($token)->postJson('/api/completions', [
            'task_id' => $task->id,
            'date' => '2026-12-15',
        ])->assertCreated();

        $this->withToken($token)->getJson('/api/checklist?date=2026-12-15')
            ->assertOk()
            ->assertJsonPath('completed_count', 1)
            ->assertJsonPath('total_count', 1)
            ->assertJsonPath('editable', true);

        // Rename task; history for 2026-12-15 should preserve snapshot title
        $this->withToken($token)->putJson("/api/tasks/{$task->id}", [
            'title' => 'Dzikir Pagi & Petang',
        ])->assertOk();

        $this->withToken($token)->getJson('/api/history?date=2026-12-15')
            ->assertOk()
            ->assertJsonPath('items.0.title', 'Dzikir Pagi');

        // Uncheck today
        $this->withToken($token)->deleteJson('/api/completions', [
            'task_id' => $task->id,
            'date' => '2026-12-15',
        ])->assertOk();

        // Older than 7 days (2026-12-07) should be rejected
        $this->withToken($token)->postJson('/api/completions', [
            'task_id' => $task->id,
            'date' => '2026-12-07',
        ])->assertStatus(422);

        Carbon::setTestNow();
    }

    public function test_recap_streaks_and_export_pdf(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 15, 10, 0, 0, 'Asia/Jakarta'));

        $user = User::factory()->create([
            'timezone' => 'Asia/Jakarta',
            'created_at' => Carbon::create(2026, 12, 10, 0, 0, 0, 'Asia/Jakarta'),
        ]);
        $token = $user->createToken('test')->plainTextToken;

        $task = Task::forceCreate([
            'user_id' => $user->id,
            'title' => 'Olahraga 20 Menit',
            'is_active' => true,
            'sort_order' => 1,
            'created_at' => Carbon::create(2026, 12, 10, 0, 0, 0, 'Asia/Jakarta'),
            'updated_at' => Carbon::create(2026, 12, 10, 0, 0, 0, 'Asia/Jakarta'),
        ]);

        foreach (['2026-12-13', '2026-12-14', '2026-12-15'] as $d) {
            $this->withToken($token)->postJson('/api/completions', [
                'task_id' => $task->id,
                'date' => $d,
            ])->assertCreated();
        }

        $this->withToken($token)->getJson('/api/recap?from=2026-12-10&to=2026-12-15')
            ->assertOk()
            ->assertJsonPath('tasks.0.completed_days', 3)
            ->assertJsonPath('tasks.0.current_streak', 3)
            ->assertJsonPath('tasks.0.longest_streak', 3);

        foreach (['list', 'matrix'] as $type) {
            $res = $this->withToken($token)->get("/api/export?from=2026-12-10&to=2026-12-15&type={$type}");
            $res->assertOk();
            $this->assertStringContainsString('application/pdf', $res->headers->get('content-type'));
            $this->assertStringStartsWith('%PDF', $res->getContent());
        }

        Carbon::setTestNow();
    }

    public function test_landing_page_forgot_password_and_ai_chat_history(): void
    {
        $this->get('/')->assertOk()->assertSee('Istiqomah');

        $user = User::factory()->create([
            'email' => 'aiuser@example.com',
            'password' => 'oldpassword123',
            'timezone' => 'Asia/Jakarta',
        ]);

        // Forgot & Reset Password
        $forgot = $this->postJson('/api/forgot-password', [
            'email' => 'aiuser@example.com',
        ])->assertOk();

        $code = $forgot->json('dev_code');
        $this->assertNotEmpty($code);

        $this->postJson('/api/reset-password', [
            'email' => 'aiuser@example.com',
            'code' => $code,
            'password' => 'newpassword456',
            'password_confirmation' => 'newpassword456',
        ])->assertOk();

        $login = $this->postJson('/api/login', [
            'email' => 'aiuser@example.com',
            'password' => 'newpassword456',
        ])->assertOk();

        $token = $login->json('token');

        // Create AI conversation with initial message
        $convRes = $this->withToken($token)->postJson('/api/ai/conversations', [
            'message' => 'Evaluasi progres minggu ini dong',
        ])->assertCreated();

        $convId = $convRes->json('conversation.id');
        $this->assertCount(2, $convRes->json('conversation.messages'));

        // Send follow-up message
        $this->withToken($token)->postJson("/api/ai/conversations/{$convId}/messages", [
            'message' => 'Tips jaga streak',
        ])->assertCreated()->assertJsonStructure(['user_message', 'assistant_message']);

        // List chat history
        $this->withToken($token)->getJson('/api/ai/conversations')
            ->assertOk()
            ->assertJsonCount(1, 'conversations')
            ->assertJsonPath('conversations.0.messages_count', 4);

        // Show conversation detail
        $this->withToken($token)->getJson("/api/ai/conversations/{$convId}")
            ->assertOk()
            ->assertJsonCount(4, 'conversation.messages');

        // Delete conversation
        $this->withToken($token)->deleteJson("/api/ai/conversations/{$convId}")
            ->assertOk();

        $this->withToken($token)->getJson('/api/ai/conversations')
            ->assertOk()
            ->assertJsonCount(0, 'conversations');
    }
}
