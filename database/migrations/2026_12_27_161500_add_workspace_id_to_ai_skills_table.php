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
        Schema::table('ai_skills', function (Blueprint $table) {
            $table->unsignedInteger('workspace_id')->nullable()->after('id');
        });

        $doppiaId = DB::table('workspaces')
            ->where('name', 'like', '%Doppia%')
            ->orderBy('id')
            ->value('id');

        $workspaceId = $doppiaId ?: DB::table('workspaces')->orderBy('id')->value('id');

        if ($workspaceId) {
            DB::table('ai_skills')
                ->whereNull('workspace_id')
                ->update(['workspace_id' => $workspaceId]);
        }

        Schema::table('ai_skills', function (Blueprint $table) {
            $table->dropUnique(['anthropic_skill_id']);
        });

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE ai_skills MODIFY workspace_id INT UNSIGNED NOT NULL');
        }

        Schema::table('ai_skills', function (Blueprint $table) {
            $table->unique(['workspace_id', 'anthropic_skill_id']);
            $table->index('workspace_id');
        });
    }

    public function down(): void
    {
        Schema::table('ai_skills', function (Blueprint $table) {
            $table->dropUnique(['workspace_id', 'anthropic_skill_id']);
            $table->dropIndex(['workspace_id']);
        });

        Schema::table('ai_skills', function (Blueprint $table) {
            $table->dropColumn('workspace_id');
            $table->unique('anthropic_skill_id');
        });
    }
};
