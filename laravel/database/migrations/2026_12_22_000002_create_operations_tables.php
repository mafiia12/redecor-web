<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Append-only: the current status of (subject, approval_type) is the newest row.
        Schema::create('approvals', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type', 20);
            $table->unsignedBigInteger('subject_id');
            $table->string('approval_type', 40);
            $table->string('status', 10);
            $table->string('approved_by_name', 160)->default('');
            $table->string('approver_organization', 160)->default('');
            $table->date('approval_date')->nullable();
            $table->string('evidence_note', 500)->default('');
            $table->string('evidence_file', 80)->nullable();
            $table->string('evidence_filename')->nullable();
            $table->string('recorded_by');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_type', 'subject_id', 'approval_type']);
        });

        Schema::create('enquiries', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->string('name', 120);
            $table->string('phone', 40);
            $table->string('email', 200)->default('');
            $table->string('company', 160)->default('');
            $table->string('country', 2);
            $table->string('service', 30);
            $table->string('project_type', 20)->default('');
            $table->decimal('area_m2', 10, 1)->nullable();
            $table->text('message')->nullable();
            $table->string('contact_method', 10)->default('whatsapp');
            $table->string('lang', 2)->default('en');
            $table->string('source_page', 200)->nullable();
            $table->string('status', 12)->default('new')->index();
            $table->foreignId('assigned_to_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('next_follow_up')->nullable()->index();
            $table->string('notify_status', 16)->default('pending')->index(); // pending | sent | failed | not_configured
            $table->unsignedTinyInteger('notify_attempts')->default(0);
            $table->string('notify_error', 300)->default('');
            $table->timestamp('notified_at')->nullable();
            $table->string('fingerprint', 64)->default('')->index();
            $table->timestamps();
            $table->index('created_at');
        });

        Schema::create('enquiry_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enquiry_id')->constrained('enquiries')->cascadeOnDelete();
            $table->string('user_email');
            $table->string('kind', 12); // status | note | assign | follow_up
            $table->string('from_value', 120)->default('');
            $table->string('to_value', 120)->default('');
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('enquiry_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enquiry_id')->constrained('enquiries')->cascadeOnDelete();
            $table->string('stored_name', 60)->unique();
            $table->string('original_name');
            $table->unsignedBigInteger('size');
            $table->string('detected_type', 10);
            $table->string('sha256', 64);
            $table->string('scan_status', 16)->default('unscanned'); // unscanned | clean | infected | error
            $table->string('scan_detail', 200)->default('');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('user_email');
            $table->string('action', 40)->index();
            $table->string('entity', 60)->index();
            $table->string('entity_id', 80)->default('');
            $table->json('changes')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('analytics_daily', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->string('name', 40);
            $table->string('path', 190)->default('');
            $table->string('lang', 2)->default('');
            $table->unsignedInteger('count')->default(0);
            $table->unique(['day', 'name', 'path', 'lang']);
        });

        Schema::create('import_logs', function (Blueprint $table) {
            $table->id();
            $table->string('user_email');
            $table->string('kind', 20); // projects | images | legacy | content-pack
            $table->string('filename');
            $table->unsignedInteger('created')->default(0);
            $table->unsignedInteger('updated')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->unsignedInteger('errors')->default(0);
            $table->string('backup_file', 300)->default('');
            $table->timestamp('created_at')->useCurrent();
        });

        // Lets the owner or the designer see unpublished content without an account.
        Schema::create('preview_links', function (Blueprint $table) {
            $table->id();
            $table->string('label', 120);
            $table->string('token_hash', 64)->unique();
            $table->dateTime('expires_at'); // not a timestamp: older MariaDB versions change the first one on every update
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->string('created_by');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['preview_links', 'import_logs', 'analytics_daily', 'audit_logs', 'enquiry_attachments', 'enquiry_events', 'enquiries', 'approvals'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
