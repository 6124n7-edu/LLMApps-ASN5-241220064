<?php

namespace App\Http\Controllers;

use App\Models\AiPersona;
use App\Models\ChatSession;
use App\Services\OllamaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;

class ChatController extends Controller
{
    public function __construct(
        private readonly OllamaService $ollamaService,
    ) {}

    public function index(Request $request): View
    {
        $sessions = ChatSession::query()
            ->where('user_id', Auth::id())
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get();

        $activeSession = null;

        if ($request->filled('session')) {
            $activeSession = $sessions->firstWhere('id', (int) $request->query('session'));
        }

        if (! $activeSession) {
            $activeSession = $sessions->first();
        }

        $activeSession?->load([
            'messages' => fn ($query) => $query->orderBy('id'),
        ]);

        $models = $this->ollamaService->listModels();
        $ollamaOnline = ! empty($models);

        if (! $ollamaOnline) {
            $models = [(string) config('services.ollama.default_model', 'llama3.2:3b')];
        }

        return view('chat.index', [
            'sessions' => $sessions,
            'activeSession' => $activeSession,
            'models' => $models,
            'ollamaOnline' => $ollamaOnline,
        ]);
    }

    public function storeSession(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'model' => ['nullable', 'string', 'max:100'],
        ]);

        $model = $validated['model'] ?? (string) config('services.ollama.default_model', 'llama3.2:3b');

        $session = ChatSession::create([
            'user_id' => Auth::id(),
            'title' => 'New Chat',
            'model' => $model,
        ]);

        return redirect()->route('chat.index', ['session' => $session->id]);
    }

    public function destroySession(ChatSession $chatSession): RedirectResponse
    {
        abort_unless($chatSession->user_id === Auth::id(), 403);

        $chatSession->delete();

        return redirect()->route('chat.index');
    }

    public function storeMessage(Request $request, ChatSession $chatSession): JsonResponse
    {
        abort_unless($chatSession->user_id === Auth::id(), 403);

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:10000'],
            'model' => ['nullable', 'string', 'max:100'],
        ]);

        $selectedModel = ! empty($validated['model'])
            ? $validated['model']
            : $chatSession->model;

        $userMessage = $chatSession->messages()->create([
            'role' => 'user',
            'content' => $validated['message'],
        ]);

        $history = $chatSession->messages()
            ->orderBy('id')
            ->get(['role', 'content'])
            ->map(fn ($msg) => [
                'role' => $msg->role,
                'content' => $msg->content,
            ])
            ->all();

        try {
            $reply = $this->ollamaService->chat($selectedModel, $history);
        } catch (RuntimeException $e) {
            $userMessage->delete();

            return response()->json([
                'message' => $e->getMessage(),
            ], 502);
        }

        $assistantMessage = $chatSession->messages()->create([
            'role' => 'assistant',
            'content' => $reply,
        ]);

        $chatSession->model = $selectedModel;

        if ($chatSession->title === 'New Chat') {
            $normalized = trim((string) preg_replace('/\s+/', ' ', $validated['message']));
            $chatSession->title = Str::limit($normalized, 50);
        }

        $chatSession->touch();
        $chatSession->save();

        return response()->json([
            'user_message' => $userMessage,
            'assistant_message' => $assistantMessage,
            'session_title' => $chatSession->title,
        ]);
    }

    /**
     * Soal 3 Poin 2: Membuat/melanjutkan sesi chat dengan Persona AI,
     * menyimpan pesan user & assistant, mengirim riwayat + options ke Ollama,
     * dan mengembalikan respons JSON terstruktur.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'chat_session_id' => ['nullable', 'exists:chat_sessions,id'],
            'ai_persona_id' => ['nullable', 'exists:ai_personas,id'],
            'message' => ['required', 'string', 'max:10000'],
            'context' => ['nullable', 'string', 'max:10000'],
            'model' => ['nullable', 'string', 'max:100'],
            'temperature' => ['nullable', 'numeric', 'between:0,2'],
            'top_p' => ['nullable', 'numeric', 'between:0,1'],
            'num_ctx' => ['nullable', 'integer', 'min:512', 'max:32768'],
            'max_tokens' => ['nullable', 'integer', 'min:1'],
            'format' => ['nullable', 'in:json'],
        ]);

        $persona = isset($validated['ai_persona_id'])
            ? AiPersona::where('user_id', Auth::id())->findOrFail($validated['ai_persona_id'])
            : null;

        $model = $validated['model']
            ?? $persona?->default_model
            ?? (string) config('services.ollama.default_model', 'llama3.2:3b');

        $defaultPromptPath = (string) config(
            'services.ollama.default_system_prompt_path',
            resource_path('prompts/bank_teller_system_prompt.txt')
        );
        $fallbackPrompt = File::exists($defaultPromptPath)
            ? trim(File::get($defaultPromptPath))
            : '';

        if (! empty($validated['chat_session_id'])) {
            $session = ChatSession::where('user_id', Auth::id())
                ->findOrFail($validated['chat_session_id']);
        } else {
            $normalizedTitle = trim((string) preg_replace('/\s+/', ' ', $validated['message']));

            $session = ChatSession::create([
                'user_id' => Auth::id(),
                'title' => Str::limit($normalizedTitle, 50),
                'model' => $model,
                'ai_persona_id' => $persona?->id,
                'system_prompt' => $persona?->system_prompt ?? $fallbackPrompt,
                'temperature' => $validated['temperature'] ?? $persona?->temperature ?? 0.0,
                'top_p' => $validated['top_p'] ?? $persona?->top_p ?? 0.9,
                'num_ctx' => $validated['num_ctx'] ?? $persona?->num_ctx ?? 4096,
                'max_tokens' => $validated['max_tokens'] ?? $persona?->max_tokens,
            ]);
        }

        $userContent = ! empty($validated['context'])
            ? "DOKUMEN KONTEKS:\n{$validated['context']}\n\nPERTANYAAN:\n{$validated['message']}"
            : $validated['message'];

        $userMessage = $session->messages()->create([
            'role' => 'user',
            'content' => $userContent,
        ]);

        $messages = [];
        if (! empty($session->system_prompt)) {
            $messages[] = [
                'role' => 'system',
                'content' => $session->system_prompt,
            ];
        }

        foreach ($session->messages()->orderBy('id')->get(['role', 'content']) as $msg) {
            $messages[] = [
                'role' => $msg->role,
                'content' => $msg->content,
            ];
        }

        $options = [
            'temperature' => $session->temperature,
            'top_p' => $session->top_p,
            'num_ctx' => $session->num_ctx,
            'max_tokens' => $session->max_tokens,
        ];

        $format = $validated['format'] ?? 'json';

        try {
            $reply = $this->ollamaService->chat($model, $messages, $options, $format);
        } catch (RuntimeException $e) {
            $userMessage->delete();

            return response()->json([
                'message' => $e->getMessage(),
            ], 502);
        }

        $assistantMessage = $session->messages()->create([
            'role' => 'assistant',
            'content' => $reply,
        ]);

        $session->touch();

        return response()->json([
            'session_id' => $session->id,
            'raw_response' => $reply,
            'parsed' => json_decode($reply, true),
            'message_id' => $assistantMessage->id,
        ], 201);
    }
}