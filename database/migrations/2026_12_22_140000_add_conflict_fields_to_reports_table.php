<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A device sent different content under an id it had already used. Only the
     * count and the latest attempt are kept, so a probe repeating itself for
     * days cannot grow the table; the refused content itself is never stored.
     */
    public function up(): void
    {
        Schema::table('reports', function (Blueprint $table): void {
            $table->unsignedInteger('conflict_count')->default(0);
            $table->timestamp('conflict_at')->nullable();
            $table->unsignedBigInteger('conflict_bytes')->nullable();
            $table->char('conflict_sha256', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('reports', fn (Blueprint $table) => $table->dropColumn([
            'conflict_count', 'conflict_at', 'conflict_bytes', 'conflict_sha256',
        ]));
    }
};
