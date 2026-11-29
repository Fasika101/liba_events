<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->timestamp('held_at')->nullable()->after('end_at');
        });

        // Existing events used end_at (or start_at) as the date people saw / printed.
        DB::table('events')->orderBy('id')->chunkById(200, function ($rows) {
            foreach ($rows as $row) {
                $held = $row->held_at ?? $row->end_at ?? $row->start_at;
                if ($held) {
                    DB::table('events')->where('id', $row->id)->update(['held_at' => $held]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('held_at');
        });
    }
};
