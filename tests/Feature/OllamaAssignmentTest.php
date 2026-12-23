<?php

namespace Tests\Feature;

use App\Models\AiPersona;
use App\Models\User;
use App\Services\OllamaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OllamaAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_persona_validation_returns_422_json_for_invalid_temperature_and_top_p(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->postJson(route('personas.store'), [
                'name' => 'Asisten HR',
                'system_prompt' => 'Anda adalah asisten HR.',
                'temperature' => 2.5,
                'top_p' => 1.2,
                'num_ctx' => 4096,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['temperature', 'top_p']);
    }

    public function test_ollama_service_filters_null_options_and_is_backward_compatible(): void
    {
        Http::fake([
            '*/api/chat' => Http::response([
                'message' => ['role' => 'assistant', 'content' => 'OK'],
            ], 200),
        ]);

        $service = new OllamaService();

        // Backward-compatible: options kosong
        $reply1 = $service->chat('llama3.2:3b', [['role' => 'user', 'content' => 'Halo']]);
        $this->assertSame('OK', $reply1);

        // Options dengan nilai null harus terfilter
        $service->chat('qwen2.5-coder:7b', [['role' => 'user', 'content' => 'Tes']], [
            'temperature' => 0.0,
            'top_p' => 0.9,
            'num_ctx' => 4096,
            'max_tokens' => null,
        ]);

        Http::assertSent(function ($request) {
            $data = $request->data();
            if (($data['model'] ?? null) === 'qwen2.5-coder:7b') {
                return isset($data['options']['temperature'])
                    && !array_key_exists('max_tokens', $data['options'])
                    && !array_key_exists('num_predict', $data['options']);
            }
            return !array_key_exists('options', $data);
        });
    }

    public function test_chat_store_saves_session_messages_and_returns_json_schema(): void
    {
        $user = User::factory()->create();
        $persona = AiPersona::create([
            'user_id' => $user->id,
            'name' => 'Asisten Teller',
            'system_prompt' => 'Jawab dalam format JSON.',
            'default_model' => 'qwen2.5-coder:7b',
            'temperature' => 0.0,
            'top_p' => 0.9,
            'num_ctx' => 4096,
        ]);

        $fakeJson = json_encode([
            'jawaban' => 'Limit transfer harian adalah Rp 50.000.000.',
            'sumber_ditemukan' => true,
            'tingkat_keyakinan' => 'tinggi',
        ]);

        Http::fake([
            '*/api/chat' => Http::response([
                'message' => ['role' => 'assistant', 'content' => $fakeJson],
            ], 200),
        ]);

        $response = $this->actingAs($user)->postJson(route('chat.store'), [
            'ai_persona_id' => $persona->id,
            'message' => 'Berapa limit transfer harian nasabah?',
            'context' => 'Limit transfer harian adalah Rp 50.000.000.',
            'format' => 'json',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('parsed.sumber_ditemukan', true)
            ->assertJsonPath('parsed.tingkat_keyakinan', 'tinggi');

        $this->assertDatabaseCount('chat_sessions', 1);
        $this->assertDatabaseCount('chat_messages', 2);
    }
}