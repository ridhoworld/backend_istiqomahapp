<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Services\AiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiController extends Controller
{
    public function __construct(private readonly AiService $aiService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $conversations = AiConversation::query()
            ->where('user_id', $request->user()->id)
            ->withCount('messages')
            ->latest('updated_at')
            ->get();

        return response()->json([
            'conversations' => $conversations,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['nullable', 'string', 'max:2000'],
            'title' => ['nullable', 'string', 'max:150'],
        ]);

        $firstMessage = trim((string) ($validated['message'] ?? ''));

        $conversation = AiConversation::create([
            'user_id' => $request->user()->id,
            'title' => $validated['title'] ?? ($firstMessage !== '' ? mb_substr($firstMessage, 0, 60) : 'Percakapan Baru'),
        ]);

        if ($firstMessage !== '') {
            AiMessage::create([
                'conversation_id' => $conversation->id,
                'role' => 'user',
                'content' => $firstMessage,
            ]);

            $reply = $this->aiService->generateReply($request->user(), $conversation, $firstMessage);

            AiMessage::create([
                'conversation_id' => $conversation->id,
                'role' => 'assistant',
                'content' => $reply,
            ]);
        }

        $conversation->load('messages');

        return response()->json([
            'conversation' => $conversation,
        ], 201);
    }

    public function show(Request $request, AiConversation $conversation): JsonResponse
    {
        $this->authorizeConversation($request, $conversation);

        $conversation->load('messages');

        return response()->json([
            'conversation' => $conversation,
        ]);
    }

    public function sendMessage(Request $request, AiConversation $conversation): JsonResponse
    {
        $this->authorizeConversation($request, $conversation);

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
        ]);

        $userText = trim($validated['message']);

        $userMsg = AiMessage::create([
            'conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => $userText,
        ]);

        if ($conversation->title === 'Percakapan Baru' || empty($conversation->title)) {
            $conversation->update([
                'title' => mb_substr($userText, 0, 60),
            ]);
        } else {
            $conversation->touch();
        }

        $replyText = $this->aiService->generateReply($request->user(), $conversation, $userText);

        $assistantMsg = AiMessage::create([
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => $replyText,
        ]);

        return response()->json([
            'user_message' => $userMsg,
            'assistant_message' => $assistantMsg,
            'conversation' => $conversation->fresh(),
        ], 201);
    }

    public function destroy(Request $request, AiConversation $conversation): JsonResponse
    {
        $this->authorizeConversation($request, $conversation);
        $conversation->delete();

        return response()->json([
            'message' => 'Riwayat percakapan dihapus.',
        ]);
    }

    private function authorizeConversation(Request $request, AiConversation $conversation): void
    {
        if ($conversation->user_id !== $request->user()->id) {
            abort(403, 'Anda tidak memiliki akses ke percakapan ini.');
        }
    }
}

