<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per stored photo. The files live under storage/app/public/{key}/{width}.webp.
        Schema::create('images', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->json('widths');
            $table->string('color', 7)->default('#D9D9D5');
            $table->string('format', 5)->default('webp');
            $table->string('sha256', 64)->nullable()->index();
            $table->string('original_name')->default('');
            $table->timestamps();
        });

        // The entries a visitor picks from. A project keeps its original type and belongs to one or more of these.
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('name_en', 120);
            $table->string('name_ar', 120)->default('');
            $table->text('intro_en')->nullable();
            $table->text('intro_ar')->nullable();
            $table->foreignId('image_id')->nullable()->constrained('images')->nullOnDelete();
            $table->boolean('is_visible')->default(true);
            $table->integer('sort_order')->default(0)->index();
            $table->timestamps();
        });

        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('name_en', 120);
            $table->string('name_ar', 120)->default('');
            $table->string('tagline_en', 200)->default('');
            $table->string('tagline_ar', 200)->default('');
            $table->text('body_en')->nullable();
            $table->text('body_ar')->nullable();
            $table->json('sections')->nullable(); // [{anchor, title_en, title_ar, text_en, text_ar, items: [{title_en, text_en, title_ar, text_ar}]}]
            $table->foreignId('image_id')->nullable()->constrained('images')->nullOnDelete();
            $table->foreignId('hero_image_id')->nullable()->constrained('images')->nullOnDelete();
            $table->string('seo_title_en', 200)->default('');
            $table->string('seo_title_ar', 200)->default('');
            $table->string('seo_description_en', 320)->default('');
            $table->string('seo_description_ar', 320)->default('');
            $table->boolean('is_visible')->default(true);
            $table->integer('sort_order')->default(0)->index();
            $table->timestamps();
        });

        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('name', 200);
            $table->string('name_ar', 200)->default('');
            $table->string('url', 300)->default('');
            $table->foreignId('logo_image_id')->nullable()->constrained('images')->nullOnDelete();
            $table->boolean('published')->default(false);
            $table->string('logo_permission', 10)->default('none')->index(); // newest approval, kept in step by Approval::record()
            $table->integer('sort_order')->default(0)->index();
            $table->timestamps();
        });

        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->string('title_en', 200);
            $table->string('title_ar', 200)->default('');
            $table->string('type', 20)->index();
            $table->string('country', 2)->index();
            $table->string('city_en', 100)->default('');
            $table->string('city_ar', 100)->default('');
            $table->unsignedSmallInteger('year')->nullable();
            $table->decimal('area_m2', 10, 1)->nullable();
            $table->string('stage', 12)->nullable(); // concept | ongoing | completed, only when confirmed
            $table->string('scope_en', 300)->default('');
            $table->string('scope_ar', 300)->default('');
            $table->string('tagline_en', 300)->default('');
            $table->string('tagline_ar', 300)->default('');
            $table->text('summary_en')->nullable();
            $table->text('summary_ar')->nullable();
            $table->text('story_en')->nullable();
            $table->text('story_ar')->nullable();
            $table->text('details_en')->nullable();
            $table->text('details_ar')->nullable();
            $table->json('highlights')->nullable(); // [{title_en, text_en, title_ar, text_ar}]
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->string('client_name', 200)->default('');
            $table->string('seo_title_en', 200)->default('');
            $table->string('seo_title_ar', 200)->default('');
            $table->string('seo_description_en', 320)->default('');
            $table->string('seo_description_ar', 320)->default('');
            $table->text('internal_note')->nullable();
            $table->boolean('featured')->default(false)->index();
            $table->boolean('published')->default(false)->index();
            $table->boolean('is_test')->default(false)->index();
            $table->string('publish_permission', 10)->default('none')->index();
            $table->integer('sort_order')->default(0)->index();
            $table->timestamps();
        });

        Schema::create('category_project', function (Blueprint $table) {
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->primary(['category_id', 'project_id']);
        });

        Schema::create('project_service', function (Blueprint $table) {
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->primary(['project_id', 'service_id']);
        });

        Schema::create('project_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('image_id')->constrained('images')->restrictOnDelete();
            $table->string('kind', 10); // render | executed
            $table->boolean('is_cover')->default(false);
            $table->string('caption_en', 300)->default('');
            $table->string('caption_ar', 300)->default('');
            $table->string('alt_en', 300)->default('');
            $table->string('alt_ar', 300)->default('');
            $table->decimal('focal_x', 4, 3)->nullable();
            $table->decimal('focal_y', 4, 3)->nullable();
            $table->string('quality_warnings', 300)->nullable();
            $table->string('quality_override_by')->nullable();
            $table->timestamp('quality_override_at')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['project_id', 'image_id']);
        });

        Schema::create('site_images', function (Blueprint $table) {
            $table->id();
            $table->string('slot', 60)->unique();
            $table->foreignId('image_id')->constrained('images')->restrictOnDelete();
            $table->string('alt_en', 300)->default('');
            $table->string('alt_ar', 300)->default('');
            $table->decimal('focal_x', 4, 3)->nullable();
            $table->decimal('focal_y', 4, 3)->nullable();
            $table->timestamps();
        });

        Schema::create('offices', function (Blueprint $table) {
            $table->id();
            $table->string('country', 2)->unique();
            $table->string('address_en', 400)->default('');
            $table->string('address_ar', 400)->default('');
            $table->string('phone', 40)->default('');
            $table->string('whatsapp', 40)->default('');
            $table->string('email', 200)->default('');
            $table->string('hours_en', 200)->default('');
            $table->string('hours_ar', 200)->default('');
            $table->string('maps_url', 500)->default('');
            $table->boolean('is_visible')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('testimonials', function (Blueprint $table) {
            $table->id();
            $table->text('quote_en')->nullable();
            $table->text('quote_ar')->nullable();
            $table->string('author', 120);
            $table->string('role_en', 160)->default('');
            $table->string('role_ar', 160)->default('');
            $table->string('company', 160)->default('');
            $table->string('approval_note', 300)->default('');
            $table->boolean('approved')->default(false);
            $table->boolean('published')->default(false);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('team_members', function (Blueprint $table) {
            $table->id();
            $table->string('name_en', 120);
            $table->string('name_ar', 120)->default('');
            $table->string('title_en', 160)->default('');
            $table->string('title_ar', 160)->default('');
            $table->foreignId('image_id')->nullable()->constrained('images')->nullOnDelete();
            $table->boolean('is_visible')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('site_documents', function (Blueprint $table) {
            $table->id();
            $table->string('slot', 40)->unique();
            $table->string('stored_name', 60);
            $table->string('filename', 160);
            $table->unsignedBigInteger('size');
            $table->boolean('published')->default(false);
            $table->timestamps();
        });

        // Texts edited from the admin panel. A key that is not here falls back to lang/{en,ar}/site.php.
        Schema::create('copy_overrides', function (Blueprint $table) {
            $table->id();
            $table->string('key', 120)->unique();
            $table->text('value_en')->nullable();
            $table->text('value_ar')->nullable();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 80)->primary();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        Schema::create('redirects', function (Blueprint $table) {
            $table->id();
            $table->string('from_path', 190)->unique();
            $table->string('to_path', 500);
            $table->unsignedSmallInteger('code')->default(301);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('hits')->default(0);
            $table->string('note', 200)->default('');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['redirects', 'settings', 'copy_overrides', 'site_documents', 'team_members', 'testimonials', 'offices', 'site_images', 'project_images', 'project_service', 'category_project', 'projects', 'clients', 'services', 'categories', 'images'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
