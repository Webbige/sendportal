<?php

declare(strict_types=1);

namespace Tests\Feature\Credits;

use App\Credits\Models\CreditHold;
use App\Credits\Models\CreditLedger;
use App\Credits\Models\CreditPackage;
use App\Credits\Services\CreditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Sendportal\Base\Models\Campaign;
use Sendportal\Base\Models\Message;
use Sendportal\Base\Models\Subscriber;
use Sendportal\Base\Services\Messages\DispatchMessage;
use Tests\TestCase;

class HttpCronCreditSettleTest extends TestCase
{
    private const SECRET = 'test-cron-secret-value';

    public function setUp(): void
    {
        parent::setUp();

        config(['sendportal-host.cron_secret' => self::SECRET]);
        config(['queue.default' => 'sync']);
    }

    #[Test]
    public function cron_does_not_release_a_sent_hold_while_queue_draft_messages_are_unsent(): void
    {
        [$workspace, $user] = $this->createUserAndWorkspace();
        $this->loginUser($user);

        $credits = app(CreditService::class);
        $this->assignCredits($credits, $workspace->id, 1000);

        $campaign = $this->createSentCampaign($workspace->id);
        $credits->reserve($workspace->id, $campaign->id, 2);
        $this->createDraftMessage($campaign);
        $this->createDraftMessage($campaign);

        $this->get('/cron/'.self::SECRET)->assertOk();

        $this->assertSame(1000, $credits->balance($workspace->id));
        $this->assertSame(2, $credits->held($workspace->id));
        $this->assertSame(998, $credits->available($workspace->id));
        $this->assertSame(
            CreditHold::STATUS_ACTIVE,
            CreditHold::query()->where('campaign_id', $campaign->id)->value('status')
        );
    }

    #[Test]
    public function cron_debits_credits_after_pending_messages_are_sent(): void
    {
        [$workspace, $user] = $this->createUserAndWorkspace();
        $this->loginUser($user);

        $credits = app(CreditService::class);
        $this->assignCredits($credits, $workspace->id, 1000);

        $campaign = $this->createSentCampaign($workspace->id);
        $credits->reserve($workspace->id, $campaign->id, 1);
        $pending = $this->createPendingMessage($campaign);

        $this->mock(DispatchMessage::class, function ($mock) use ($pending): void {
            $mock->shouldReceive('handle')
                ->once()
                ->andReturnUsing(function (Message $message) use ($pending): string {
                    $this->assertSame($pending->id, $message->id);
                    $message->update(['sent_at' => now()]);

                    return 'ses-message-id';
                });
        });

        $this->get('/cron/'.self::SECRET)->assertOk();

        $this->assertNotNull($pending->fresh()->sent_at);
        $this->assertSame(999, $credits->balance($workspace->id));
        $this->assertSame(0, $credits->held($workspace->id));
        $this->assertSame(999, $credits->available($workspace->id));
        $this->assertSame(-1, (int) CreditLedger::query()
            ->where('workspace_id', $workspace->id)
            ->where('type', CreditLedger::TYPE_CONSUME)
            ->sum('amount'));
    }

    private function assignCredits(CreditService $credits, int $workspaceId, int $amount): void
    {
        $package = CreditPackage::query()->firstOrCreate(
            ['credits' => $amount],
            [
                'price_cents' => 5000,
                'is_active' => true,
                'sort_order' => 1,
            ]
        );
        $credits->assignPackage($workspaceId, $package);
    }

    private function createSentCampaign(int $workspaceId): Campaign
    {
        return Campaign::factory()->sent()->create([
            'workspace_id' => $workspaceId,
            'save_as_draft' => true,
        ]);
    }

    private function createDraftMessage(Campaign $campaign): Message
    {
        $subscriber = Subscriber::factory()->create([
            'workspace_id' => $campaign->workspace_id,
            'unsubscribed_at' => null,
        ]);

        return Message::factory()->pending()->create([
            'workspace_id' => $campaign->workspace_id,
            'subscriber_id' => $subscriber->id,
            'source_type' => Campaign::class,
            'source_id' => $campaign->id,
            'queued_at' => now(),
            'sent_at' => null,
        ]);
    }

    private function createPendingMessage(Campaign $campaign): Message
    {
        $subscriber = Subscriber::factory()->create([
            'workspace_id' => $campaign->workspace_id,
            'unsubscribed_at' => null,
        ]);

        return Message::factory()->pending()->create([
            'workspace_id' => $campaign->workspace_id,
            'subscriber_id' => $subscriber->id,
            'source_type' => Campaign::class,
            'source_id' => $campaign->id,
            'queued_at' => null,
            'sent_at' => null,
        ]);
    }
}
