<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Same phone number, grouped the way it is said. Clients now have their own page only, so the old home page switch goes. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['phone', 'whatsapp'] as $field) {
            DB::table('offices')->where($field, '+20 10 06602371')->update([$field => '+20 100 660 2371']);
        }
        DB::table('settings')->where('key', 'show_clients_on_home')->delete();
    }

    public function down(): void {}
};
