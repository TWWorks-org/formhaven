<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// What happened to one form in one month, counted when it happens: a failure row is deleted when
// the email is sent again and messages are pruned by retention (or never kept), so neither can be
// counted afterwards. A row's created_at is when counting started for that form in that month, so
// the first month of counting is labelled from that day, not from the 1st.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('form_monthly_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_id')->constrained()->cascadeOnDelete();
            $table->string('month', 7); // YYYY-MM, UTC
            $table->unsignedInteger('received')->default(0);  // real (non-spam) messages, by the month received
            $table->unsignedInteger('spam')->default(0);      // spam messages, by the month received
            $table->unsignedInteger('sent')->default(0);      // submission emails accepted for sending
            $table->unsignedInteger('resent')->default(0);    // of those, Send again, by the month the email first failed
            $table->unsignedInteger('refused')->default(0);   // failed after the last try: bounced, suppressed or error
            $table->unsignedInteger('held')->default(0);      // held by a daily email limit, never attempted
            $table->timestamps();
            $table->unique(['form_id', 'month']);
        });

        // A Send again that fails again is the same email still failing: its new row keeps when the
        // email first failed, so the month it is counted in can still tell it waits.
        Schema::table('delivery_failures', function (Blueprint $table) {
            $table->timestamp('first_failed_at')->nullable();
        });

        // Counting starts now for every form that exists: its first row says so.
        $now = now();
        DB::table('forms')->orderBy('id')->pluck('id')->chunk(500)->each(fn ($ids) => DB::table('form_monthly_counts')->insert(
            $ids->map(fn ($id) => ['form_id' => $id, 'month' => $now->format('Y-m'), 'created_at' => $now, 'updated_at' => $now])->all(),
        ));
    }

    public function down(): void
    {
        Schema::table('delivery_failures', function (Blueprint $table) {
            $table->dropColumn('first_failed_at');
        });
        Schema::dropIfExists('form_monthly_counts');
    }
};
