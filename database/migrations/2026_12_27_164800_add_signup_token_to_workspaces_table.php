<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->string('signup_token', 64)->nullable()->unique()->after('name');
        });

        $ids = DB::table('workspaces')->whereNull('signup_token')->orderBy('id')->pluck('id');

        foreach ($ids as $id) {
            do {
                $token = bin2hex(random_bytes(16));
            } while (DB::table('workspaces')->where('signup_token', $token)->exists());

            DB::table('workspaces')->where('id', $id)->update(['signup_token' => $token]);
        }
    }

    public function down(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropUnique(['signup_token']);
            $table->dropColumn('signup_token');
        });
    }
};
