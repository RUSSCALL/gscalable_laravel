<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('timesheets', function (Blueprint $table) {
            $table->id();
            // Restricted: pay records outlive any change to the account.
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->date('week_start');
            $table->string('status', 20)->default('draft');
            $table->decimal('total_hours', 6, 2)->default(0);
            $table->text('employee_note')->nullable();
            // The employee's zone when last saved, so its deadline reads the same if they later move.
            $table->string('timezone', 64);
            $table->timestamp('certified_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'week_start']);
            $table->index(['week_start', 'status']);
        });

        // A row exists only for a day with hours on it.
        Schema::create('timesheet_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('timesheet_id')->constrained()->cascadeOnDelete();
            $table->date('work_date');
            $table->decimal('hours', 4, 2);
            $table->timestamps();
            $table->unique(['timesheet_id', 'work_date']);
        });

        Schema::create('timesheet_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('timesheet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 20);
            $table->text('note')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timesheet_activities');
        Schema::dropIfExists('timesheet_entries');
        Schema::dropIfExists('timesheets');
    }
};
