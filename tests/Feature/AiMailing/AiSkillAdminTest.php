<?php

declare(strict_types=1);

namespace Tests\Feature\AiMailing;

use App\AiMailing\Models\AiSkill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AiSkillAdminTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function non_admin_cannot_manage_ai_skills(): void
    {
        $user = $this->createUserWithWorkspace();
        $this->loginUser($user);

        $this->get(route('admin.ai-skills.index'))->assertForbidden();
    }

    #[Test]
    public function admin_can_create_skill_by_pasting_skill_id(): void
    {
        $user = $this->createUserWithWorkspace();
        $user->forceFill(['is_admin' => true])->save();
        $this->loginUser($user);

        $response = $this->post(route('admin.ai-skills.store'), [
            'name' => 'Wim newsletter skill',
            'anthropic_skill_id' => 'skill_01AbCdEfGhIjKlMnOpQrStUv',
            'version' => 'latest',
            'is_default' => '1',
        ]);

        $response->assertRedirect(route('admin.ai-skills.index'));

        $this->assertDatabaseHas('ai_skills', [
            'name' => 'Wim newsletter skill',
            'anthropic_skill_id' => 'skill_01AbCdEfGhIjKlMnOpQrStUv',
            'version' => 'latest',
            'is_default' => 1,
        ]);
    }

    #[Test]
    public function admin_can_update_and_delete_skill(): void
    {
        $user = $this->createUserWithWorkspace();
        $user->forceFill(['is_admin' => true])->save();
        $this->loginUser($user);

        $skill = AiSkill::query()->create([
            'name' => 'Old',
            'anthropic_skill_id' => 'skill_01OldSkillIdxxxxxxxxxx',
            'version' => 'latest',
            'is_default' => false,
        ]);

        $this->put(route('admin.ai-skills.update', $skill), [
            'name' => 'Updated',
            'anthropic_skill_id' => 'skill_01OldSkillIdxxxxxxxxxx',
            'version' => 'skver_01PinnedVersionxxxxxx',
            'is_default' => '1',
        ])->assertRedirect(route('admin.ai-skills.index'));

        $this->assertDatabaseHas('ai_skills', [
            'id' => $skill->id,
            'name' => 'Updated',
            'version' => 'skver_01PinnedVersionxxxxxx',
            'is_default' => 1,
        ]);

        $this->delete(route('admin.ai-skills.destroy', $skill))
            ->assertRedirect(route('admin.ai-skills.index'));

        $this->assertDatabaseMissing('ai_skills', ['id' => $skill->id]);
    }

    #[Test]
    public function setting_default_clears_previous_default(): void
    {
        $user = $this->createUserWithWorkspace();
        $user->forceFill(['is_admin' => true])->save();
        $this->loginUser($user);

        $first = AiSkill::query()->create([
            'name' => 'First',
            'anthropic_skill_id' => 'skill_01Firstxxxxxxxxxxxxxxx',
            'version' => 'latest',
            'is_default' => true,
        ]);

        $this->post(route('admin.ai-skills.store'), [
            'name' => 'Second',
            'anthropic_skill_id' => 'skill_01Secondxxxxxxxxxxxxxx',
            'version' => 'latest',
            'is_default' => '1',
        ])->assertRedirect(route('admin.ai-skills.index'));

        $this->assertFalse($first->fresh()->is_default);
        $this->assertTrue(
            AiSkill::query()->where('anthropic_skill_id', 'skill_01Secondxxxxxxxxxxxxxx')->first()->is_default
        );
    }
}
