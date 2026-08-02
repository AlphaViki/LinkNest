<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add indexes that match the actual message query patterns:
     *  - pagination / catch-up filter conversation_id and order by id
     *  - unread counts filter conversation_id + read_at IS NULL
     *  - media expiry sweeps filter media_expires_at
     */
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->index(['conversation_id', 'id'], 'messages_conv_id_idx');
            $table->index(['conversation_id', 'read_at'], 'messages_conv_read_idx');
            $table->index('media_expires_at', 'messages_media_expires_idx');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex('messages_conv_id_idx');
            $table->dropIndex('messages_conv_read_idx');
            $table->dropIndex('messages_media_expires_idx');
        });
    }
};
