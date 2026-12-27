<?php

declare(strict_types=1);

namespace Tests\Feature\Messages;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Sendportal\Base\Models\Campaign;
use Sendportal\Base\Models\Message;
use Sendportal\Base\Models\Subscriber;
use Tests\TestCase;

class DeleteSelectedDraftsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function draft_index_shows_delete_selected_button(): void
    {
        [$workspace, $user] = $this->createUserAndWorkspace();
        $this->loginUser($user);

        $this->createDraftMessage($workspace->id);

        $this->get(route('sendportal.messages.draft'))
            ->assertOk()
            ->assertSee(__('Delete Selected'), false)
            ->assertSee(route('sendportal.messages.delete-selected'), false);
    }

    #[Test]
    public function dutch_locale_shows_dutch_delete_selected_label(): void
    {
        [$workspace, $user] = $this->createUserAndWorkspace();
        $user->forceFill(['locale' => 'nl'])->save();
        $this->loginUser($user);

        $this->createDraftMessage($workspace->id);

        $this->get(route('sendportal.messages.draft'))
            ->assertOk()
            ->assertSee('Geselecteerde verwijderen', false);
    }

    #[Test]
    public function selected_drafts_are_deleted_and_unselected_drafts_remain(): void
    {
        [$workspace, $user] = $this->createUserAndWorkspace();
        $this->loginUser($user);

        $keep = $this->createDraftMessage($workspace->id);
        $deleteA = $this->createDraftMessage($workspace->id);
        $deleteB = $this->createDraftMessage($workspace->id);

        $this->from(route('sendportal.messages.draft'))
            ->post(route('sendportal.messages.delete-selected'), [
                'messages' => [$deleteA->id, $deleteB->id],
            ])
            ->assertRedirect(route('sendportal.messages.draft'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('sendportal_messages', ['id' => $deleteA->id]);
        $this->assertDatabaseMissing('sendportal_messages', ['id' => $deleteB->id]);
        $this->assertDatabaseHas('sendportal_messages', ['id' => $keep->id]);
    }

    #[Test]
    public function sent_messages_are_not_deleted(): void
    {
        [$workspace, $user] = $this->createUserAndWorkspace();
        $this->loginUser($user);

        $draft = $this->createDraftMessage($workspace->id);
        $sent = $this->createSentMessage($workspace->id);

        $this->from(route('sendportal.messages.draft'))
            ->post(route('sendportal.messages.delete-selected'), [
                'messages' => [$draft->id, $sent->id],
            ])
            ->assertRedirect(route('sendportal.messages.draft'));

        $this->assertDatabaseMissing('sendportal_messages', ['id' => $draft->id]);
        $this->assertDatabaseHas('sendportal_messages', [
            'id' => $sent->id,
            'sent_at' => $sent->sent_at,
        ]);
    }

    #[Test]
    public function posting_only_sent_ids_does_not_delete_them(): void
    {
        [$workspace, $user] = $this->createUserAndWorkspace();
        $this->loginUser($user);

        $sent = $this->createSentMessage($workspace->id);

        $this->from(route('sendportal.messages.draft'))
            ->post(route('sendportal.messages.delete-selected'), [
                'messages' => [$sent->id],
            ])
            ->assertRedirect(route('sendportal.messages.draft'))
            ->assertSessionHasErrors();

        $this->assertDatabaseHas('sendportal_messages', ['id' => $sent->id]);
    }

    #[Test]
    public function drafts_from_another_workspace_are_not_deleted(): void
    {
        [$workspace, $user] = $this->createUserAndWorkspace();
        $this->loginUser($user);

        $own = $this->createDraftMessage($workspace->id);
        [$otherWorkspace] = $this->createUserAndWorkspace();
        $foreign = $this->createDraftMessage($otherWorkspace->id);

        $this->post(route('sendportal.messages.delete-selected'), [
            'messages' => [$own->id, $foreign->id],
        ])->assertRedirect(route('sendportal.messages.draft'));

        $this->assertDatabaseMissing('sendportal_messages', ['id' => $own->id]);
        $this->assertDatabaseHas('sendportal_messages', ['id' => $foreign->id]);
    }

    #[Test]
    public function empty_selection_is_rejected(): void
    {
        [$workspace, $user] = $this->createUserAndWorkspace();
        $this->loginUser($user);

        $draft = $this->createDraftMessage($workspace->id);

        $this->from(route('sendportal.messages.draft'))
            ->post(route('sendportal.messages.delete-selected'), [
                'messages' => [],
            ])
            ->assertRedirect(route('sendportal.messages.draft'))
            ->assertSessionHasErrors();

        $this->assertDatabaseHas('sendportal_messages', ['id' => $draft->id]);
    }

    private function createDraftMessage(int $workspaceId): Message
    {
        return $this->createMessage($workspaceId, sent: false);
    }

    private function createSentMessage(int $workspaceId): Message
    {
        return $this->createMessage($workspaceId, sent: true);
    }

    private function createMessage(int $workspaceId, bool $sent): Message
    {
        $campaign = Campaign::factory()->create([
            'workspace_id' => $workspaceId,
        ]);
        $subscriber = Subscriber::factory()->create([
            'workspace_id' => $workspaceId,
            'unsubscribed_at' => null,
        ]);

        return Message::factory()->create([
            'workspace_id' => $workspaceId,
            'subscriber_id' => $subscriber->id,
            'source_type' => Campaign::class,
            'source_id' => $campaign->id,
            'queued_at' => now(),
            'sent_at' => $sent ? now() : null,
        ]);
    }
}
