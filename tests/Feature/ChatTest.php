<?php

namespace Tests\Feature;

use App\Models\ChatSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChatTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login_when_accessing_chat(): void
    {
        $response = $this->get('/chat');

        $response->assertRedirect('/login');
    }

    public function test_authenticated_user_can_open_chat_and_see_models_from_ollama(): void
    {
        Http::fake([
            '*/api/tags' => Http::response([
                'models' => [
                    ['name' => 'qwen2.5-coder:7b'],
                    ['name' => 'llama3.2:3b'],
                    ['name' => 'nomic-embed-text:latest'],
                ],
            ], 200),
        ]);

        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/chat');

        $response
            ->assertOk()
            ->assertSee('qwen2.5-coder:7b')
            ->assertSee('llama3.2:3b')
            ->assertDontSee('nomic-embed-text:latest')
            ->assertSee('Online');
    }

    public function test_user_can_create_chat_session_and_send_message_to_ollama(): void
    {
        Http::fake([
            '*/api/chat' => Http::response([
                'message' => [
                    'role' => 'assistant',
                    'content' => 'Halo! Saya siap membantu Anda.',
                ],
            ], 200),
        ]);

        $user = User::factory()->create();

        $createResponse = $this
            ->actingAs($user)
            ->post(route('chat.sessions.store'), [
                'model' => 'qwen2.5-coder:7b',
            ]);

        $session = ChatSession::where('user_id', $user->id)->first();
        $this->assertNotNull($session);

        $createResponse->assertRedirect(route('chat.index', ['session' => $session->id]));

        $messageResponse = $this
            ->actingAs($user)
            ->postJson(route('chat.messages.store', $session), [
                'message' => 'Halo Ollama, apa kabar?',
                'model' => 'qwen2.5-coder:7b',
            ]);

        $messageResponse
            ->assertOk()
            ->assertJsonPath('user_message.role', 'user')
            ->assertJsonPath('user_message.content', 'Halo Ollama, apa kabar?')
            ->assertJsonPath('assistant_message.role', 'assistant')
            ->assertJsonPath('assistant_message.content', 'Halo! Saya siap membantu Anda.')
            ->assertJsonPath('session_title', 'Halo Ollama, apa kabar?');

        $this->assertDatabaseHas('chat_messages', [
            'chat_session_id' => $session->id,
            'role' => 'user',
            'content' => 'Halo Ollama, apa kabar?',
        ]);

        $this->assertDatabaseHas('chat_messages', [
            'chat_session_id' => $session->id,
            'role' => 'assistant',
            'content' => 'Halo! Saya siap membantu Anda.',
        ]);
    }

    public function test_other_user_cannot_send_message_to_or_delete_another_users_session(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $session = ChatSession::create([
            'user_id' => $owner->id,
            'title' => 'Sesi Milik Owner',
            'model' => 'llama3.2:3b',
        ]);

        $this->actingAs($otherUser)
            ->postJson(route('chat.messages.store', $session), [
                'message' => 'Pesan tidak sah',
            ])
            ->assertForbidden();

        $this->actingAs($otherUser)
            ->delete(route('chat.sessions.destroy', $session))
            ->assertForbidden();

        $this->assertDatabaseHas('chat_sessions', [
            'id' => $session->id,
        ]);
        $this->assertDatabaseCount('chat_messages', 0);
    }

    public function test_ollama_connection_failure_returns_502_and_leaves_no_dangling_message(): void
    {
        Http::fake([
            '*/api/chat' => function () {
                throw new ConnectionException('Connection refused');
            },
        ]);

        $user = User::factory()->create();

        $session = ChatSession::create([
            'user_id' => $user->id,
            'title' => 'New Chat',
            'model' => 'llama3.2:3b',
        ]);

        $response = $this
            ->actingAs($user)
            ->postJson(route('chat.messages.store', $session), [
                'message' => 'Halo saat Ollama mati',
            ]);

        $response
            ->assertStatus(502)
            ->assertJsonStructure(['message']);

        $this->assertDatabaseCount('chat_messages', 0);
        $this->assertSame('New Chat', $session->fresh()->title);
    }
}
