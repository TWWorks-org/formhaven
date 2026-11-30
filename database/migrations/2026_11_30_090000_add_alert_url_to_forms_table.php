<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forms', function (Blueprint $table) {
            // Where alerts about the form go besides email (a delivery that failed, a form gone quiet).
            // Signed with the same secret as the webhook.
            $table->string('alert_url', 2048)->nullable();
            // The last alert sent there, shown on the form page: a status code, or the reason it failed.
            $table->unsignedSmallInteger('alert_last_status')->nullable();
            $table->string('alert_last_error', 500)->nullable();
            $table->timestamp('alert_last_at')->nullable();
            // When the current quiet spell was alerted; a real message clears it, so the next spell alerts again.
            $table->timestamp('quiet_alerted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('forms', function (Blueprint $table) {
            $table->dropColumn(['alert_url', 'alert_last_status', 'alert_last_error', 'alert_last_at', 'quiet_alerted_at']);
        });
    }
};
