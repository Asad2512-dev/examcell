<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automation_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('examination_id')->constrained()->restrictOnDelete();
            $t->string('key', 60);
            $t->boolean('enabled')->default(true);
            $t->string('mode')->default('semi');
            $t->json('settings')->nullable();
            $t->timestamps();
            $t->unique(['examination_id', 'key']);
        });
        Schema::create('automation_runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('automation_rule_id')->constrained()->restrictOnDelete();
            $t->foreignId('examination_id')->constrained()->restrictOnDelete();
            $t->foreignId('academic_session_id')->constrained()->restrictOnDelete();
            $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('idempotency_key', 64)->unique();
            $t->string('status')->default('queued')->index();
            $t->unsignedInteger('attempts')->default(0);
            $t->json('configuration');
            $t->json('details')->nullable();
            $t->string('error')->nullable();
            $t->string('batch_id')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
            $t->index(['examination_id', 'created_at']);
        });
        Schema::create('automation_run_steps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('automation_run_id')->constrained()->cascadeOnDelete();
            $t->string('key');
            $t->string('status');
            $t->json('details')->nullable();
            $t->timestamps();
            $t->unique(['automation_run_id', 'key']);
        });
        Schema::create('automation_approvals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('automation_run_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('status')->default('pending');
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->text('reason')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
        });
        Schema::create('automation_deliveries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('examination_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('event_key', 160);
            $t->timestamps();
            $t->unique(['examination_id', 'user_id', 'event_key'], 'automation_delivery_unique');
        });
        Schema::create('job_batches', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->string('name');
            $t->integer('total_jobs');
            $t->integer('pending_jobs');
            $t->integer('failed_jobs');
            $t->longText('failed_job_ids');
            $t->mediumText('options')->nullable();
            $t->integer('cancelled_at')->nullable();
            $t->integer('created_at');
            $t->integer('finished_at')->nullable();
        });
        Schema::table('exam_courses', function (Blueprint $t) {
            $t->boolean('lock_marks_after_deadline')->default(false);
            $t->timestamp('marks_reopened_until')->nullable();
        });
        Schema::table('result_batches', fn (Blueprint $t) => $t->timestamp('publish_at')->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('result_batches', fn (Blueprint $t) => $t->dropColumn('publish_at'));
        Schema::table('exam_courses', fn (Blueprint $t) => $t->dropColumn(['lock_marks_after_deadline', 'marks_reopened_until']));
        foreach (['automation_deliveries', 'automation_approvals', 'automation_run_steps', 'automation_runs', 'automation_rules', 'job_batches'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
