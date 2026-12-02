<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cancellation_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->string('stripe_subscription_id')->nullable()->index();
            $table->string('reason_code', 40);
            $table->text('comment')->nullable();
            $table->string('plan', 60)->nullable();
            $table->boolean('was_trial')->default(false);
            $table->unsignedInteger('tenure_days')->nullable();
            $table->unsignedInteger('activation_count')->nullable();
            $table->string('source', 20)->default('in_app');
            $table->timestamp('canceled_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cancellation_feedback');
    }
};
