<?php

declare(strict_types=1);

namespace Tests\Feature\Workspaces;

use App\Models\User;
use App\Models\Workspace;
use App\Services\Workspaces\AddWorkspaceMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WorkspacesControllerTest extends TestCase
{
    use RefreshDatabase;
    use WithFaker;

    #[Test]
    public function a_user_can_see_an_index_of_their_workspaces()
    {
        // given
        $user = User::factory()->create();

        $workspaces = Workspace::factory()->count(2)->create(['owner_id' => $user->id]);

        foreach ($workspaces as $workspace) {
            (new AddWorkspaceMember())->handle($workspace, $user, Workspace::ROLE_OWNER);
        }

        // when
        $this->loginUser($user);
        $response = $this->get(route('workspaces.index'));

        // then
        $response->assertOk();
        $response->assertSee($workspaces[0]->name);
        $response->assertSee($workspaces[1]->name);
    }

    #[Test]
    public function a_non_admin_does_not_see_the_add_workspace_form()
    {
        $user = $this->createUserWithWorkspace();
        $this->loginUser($user);

        $this->get(route('workspaces.index'))
            ->assertOk()
            ->assertDontSee('id="create-workspace-name"', false)
            ->assertDontSee(__('Add Workspace'), false);
    }

    #[Test]
    public function a_non_admin_cannot_create_a_workspace()
    {
        $user = $this->createUserWithWorkspace();
        $this->loginUser($user);

        $this->post(route('workspaces.store'), [
            'name' => 'Customer extra workspace',
        ])->assertForbidden();

        $this->assertDatabaseMissing('workspaces', [
            'name' => 'Customer extra workspace',
            'owner_id' => $user->id,
        ]);
    }

    #[Test]
    public function an_admin_can_see_the_add_workspace_form()
    {
        $user = $this->createUserWithWorkspace();
        $user->forceFill(['is_admin' => true])->save();
        $this->loginUser($user);

        $this->get(route('workspaces.index'))
            ->assertOk()
            ->assertSee('id="create-workspace-name"', false)
            ->assertSee(__('Add Workspace'), false);
    }

    #[Test]
    public function an_admin_can_create_a_new_workspace()
    {
        $user = $this->createUserWithWorkspace();
        $user->forceFill(['is_admin' => true])->save();

        $newWorkspaceName = $this->faker->company();

        $this->loginUser($user);
        $response = $this->post(
            route('workspaces.store'),
            [
                'name' => $newWorkspaceName,
            ]
        );

        $response->assertRedirect(route('workspaces.index'));

        $this->assertDatabaseHas(
            'workspaces',
            [
                'name' => $newWorkspaceName,
                'owner_id' => $user->id,
            ]
        );

        $newWorkspace = Workspace::where('name', $newWorkspaceName)->first();

        $this->assertDatabaseHas(
            'workspace_users',
            [
                'workspace_id' => $newWorkspace->id,
                'user_id' => $user->id,
                'role' => Workspace::ROLE_OWNER,
            ]
        );
    }
}
