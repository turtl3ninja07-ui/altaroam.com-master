<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** "Request a stay" submissions and the manager-maintained availability calendar. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refuge_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('refuge_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->date('arrival_date');
            $table->unsignedTinyInteger('nights');
            $table->unsignedSmallInteger('people');
            $table->string('name');
            $table->string('email', 191);
            $table->string('phone', 50)->nullable();
            $table->text('message')->nullable();
            $table->string('locale', 5)->default('el');
            $table->string('status', 20)->default('new'); // new | answered | archived
            $table->string('notified_email', 191)->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
            $table->index(['refuge_id', 'status']);
        });

        Schema::create('refuge_availabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('refuge_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 20); // open | closed | full
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['refuge_id', 'starts_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refuge_availabilities');
        Schema::dropIfExists('refuge_requests');
    }
};
