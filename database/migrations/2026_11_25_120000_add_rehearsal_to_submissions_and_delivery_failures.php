<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A rehearsal is a sample message the owner made, with a refusal that no inbox ever gave. Both
// rows carry the flag, and both models leave flagged rows out of every query by default, so
// nothing that counts, bills or reports real activity can see them.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('submissions', function (Blueprint $table) {
            $table->boolean('rehearsal')->default(false);
        });

        Schema::table('delivery_failures', function (Blueprint $table) {
            $table->boolean('rehearsal')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('delivery_failures', function (Blueprint $table) {
            $table->dropColumn('rehearsal');
        });

        Schema::table('submissions', function (Blueprint $table) {
            $table->dropColumn('rehearsal');
        });
    }
};
