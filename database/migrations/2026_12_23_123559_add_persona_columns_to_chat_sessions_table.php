<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_sessions', function (Blueprint $table) {
            $table->foreignId('ai_persona_id')
                ->nullable()
                ->constrained('ai_personas')
                ->nullOnDelete();
            $table->longText('system_prompt')->nullable();
            $table->float('temperature')->nullable();
            $table->float('top_p')->nullable();
            $table->integer('num_ctx')->nullable();
            $table->integer('max_tokens')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('chat_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ai_persona_id');
            $table->dropColumn([
                'system_prompt',
                'temperature',
                'top_p',
                'num_ctx',
                'max_tokens',
            ]);
        });
    }
};