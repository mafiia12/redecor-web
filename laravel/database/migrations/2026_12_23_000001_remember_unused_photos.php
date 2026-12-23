<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Photos that nothing uses any more are deleted after a while. This is the day they were last seen in use. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('images', fn (Blueprint $table) => $table->timestamp('unused_since')->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('images', fn (Blueprint $table) => $table->dropColumn('unused_since'));
    }
};
