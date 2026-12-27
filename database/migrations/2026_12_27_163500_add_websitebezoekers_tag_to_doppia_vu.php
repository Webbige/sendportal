<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('workspaces') || ! Schema::hasTable('sendportal_tags')) {
            return;
        }

        $workspaceId = DB::table('workspaces')
            ->where('name', 'Doppia Vu')
            ->orderBy('id')
            ->value('id');

        if (! $workspaceId) {
            return;
        }

        $exists = DB::table('sendportal_tags')
            ->where('workspace_id', $workspaceId)
            ->where('name', 'Websitebezoekers')
            ->exists();

        if ($exists) {
            return;
        }

        DB::table('sendportal_tags')->insert([
            'workspace_id' => $workspaceId,
            'name' => 'Websitebezoekers',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('sendportal_tags')) {
            return;
        }

        $workspaceId = DB::table('workspaces')
            ->where('name', 'Doppia Vu')
            ->orderBy('id')
            ->value('id');

        if (! $workspaceId) {
            return;
        }

        $tagId = DB::table('sendportal_tags')
            ->where('workspace_id', $workspaceId)
            ->where('name', 'Websitebezoekers')
            ->value('id');

        if (! $tagId) {
            return;
        }

        if (Schema::hasTable('sendportal_tag_subscriber')) {
            DB::table('sendportal_tag_subscriber')->where('tag_id', $tagId)->delete();
        }

        DB::table('sendportal_tags')->where('id', $tagId)->delete();
    }
};
