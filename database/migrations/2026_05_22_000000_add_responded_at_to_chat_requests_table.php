<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_requests', function (Blueprint $table) {
            $table->timestamp('responded_at')->nullable()->after('expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('chat_requests', function (Blueprint $table) {
            $table->dropColumn('responded_at');
        });
    }
};
