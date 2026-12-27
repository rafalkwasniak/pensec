<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A repair guide is written in several requests. Each finished one is kept
     * here, so an interrupted guide carries on instead of paying again.
     */
    public function up(): void
    {
        Schema::create('report_narrative_parts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('report_narrative_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence');

            // Numbers of the problems this request asks about.
            $table->json('numbers');
            $table->string('status', 16);
            $table->mediumText('content')->nullable();
            $table->string('model', 64)->nullable();
            $table->unsignedInteger('input_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->timestamps();

            $table->unique(['report_narrative_id', 'sequence']);
        });

        // Null for documents written before guides had a plan; those keep
        // rendering the way they were made.
        Schema::table('report_narratives', function (Blueprint $table): void {
            $table->json('plan')->nullable()->after('facts');
        });
    }

    public function down(): void
    {
        Schema::table('report_narratives', fn (Blueprint $table) => $table->dropColumn('plan'));
        Schema::dropIfExists('report_narrative_parts');
    }
};
