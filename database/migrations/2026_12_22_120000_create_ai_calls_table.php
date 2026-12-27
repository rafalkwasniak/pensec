<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per paid request, written before the request is sent. Holds
     * numbers and codes only, never a prompt, an answer or client data.
     */
    public function up(): void
    {
        Schema::create('ai_calls', function (Blueprint $table): void {
            $table->id();

            // The money stays spent when the report is deleted.
            $table->foreignId('report_id')->nullable()->constrained()->nullOnDelete();
            $table->string('purpose', 32);
            $table->string('model', 64);
            $table->string('status', 16);

            // Millionths of a dollar. `cost_micro` starts at the reservation and
            // drops to the real cost once the provider has reported usage.
            $table->unsignedBigInteger('reserved_micro');
            $table->unsignedBigInteger('cost_micro');

            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->unsignedInteger('reasoning_tokens')->nullable();
            $table->unsignedTinyInteger('attempts')->default(1);
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('error_code', 32)->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_calls');
    }
};
