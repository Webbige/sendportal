<?php

declare(strict_types=1);

namespace Tests\Unit\Credits;

use App\Credits\Exceptions\InsufficientCreditsException;
use App\Credits\Models\CreditHold;
use App\Credits\Models\CreditLedger;
use App\Credits\Models\CreditPackage;
use App\Credits\Services\CreditService;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Sendportal\Base\Models\Campaign;
use Sendportal\Base\Models\CampaignStatus;
use Sendportal\Base\Models\Message;
use Sendportal\Base\Models\Subscriber;
use Tests\TestCase;

class CreditServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_available_balance_accounts_for_holds(): void
    {
        $workspace = Workspace::factory()->create();
        $service = app(CreditService::class);

        $this->assignCredits($service, $workspace->id, 1000);

        $this->assertSame(1000, $service->available($workspace->id));

        $service->reserve($workspace->id, 42, 250);

        $this->assertSame(750, $service->available($workspace->id));
        $this->assertSame(1000, $service->balance($workspace->id));
        $this->assertSame(250, $service->held($workspace->id));
    }

    public function test_reserve_fails_when_insufficient(): void
    {
        $workspace = Workspace::factory()->create();
        $service = app(CreditService::class);

        $this->expectException(InsufficientCreditsException::class);

        $service->reserve($workspace->id, 99, 1);
    }

    public function test_settle_writes_consume_ledger_entry(): void
    {
        $workspace = Workspace::factory()->create();
        $service = app(CreditService::class);

        $this->assignCredits($service, $workspace->id, 500);

        $campaign = Campaign::query()->create([
            'workspace_id' => $workspace->id,
            'name' => 'Settle test campaign',
            'status_id' => CampaignStatus::STATUS_QUEUED,
            'subject' => 'Hello',
            'content' => 'Body',
            'from_name' => 'Test',
            'from_email' => 'test@example.com',
            'is_open_tracking' => true,
            'is_click_tracking' => true,
            'send_to_all' => true,
            'save_as_draft' => false,
        ]);

        $service->reserve($workspace->id, $campaign->id, 100);
        $service->recordConsumption($campaign->id);
        $service->recordConsumption($campaign->id);

        $campaign->update(['status_id' => CampaignStatus::STATUS_SENT]);

        $this->assertSame(1, $service->settleDueHolds());
        $this->assertSame(498, $service->balance($workspace->id));
        $this->assertSame(0, $service->held($workspace->id));
    }

    public function test_available_stays_down_after_consumption_until_settle(): void
    {
        $workspace = Workspace::factory()->create();
        $service = app(CreditService::class);
        $this->assignCredits($service, $workspace->id, 1000);

        $campaign = $this->createCampaign($workspace->id, CampaignStatus::STATUS_QUEUED);
        $service->reserve($workspace->id, $campaign->id, 2);
        $service->recordConsumption($campaign->id);
        $service->recordConsumption($campaign->id);

        $this->assertSame(1000, $service->balance($workspace->id));
        $this->assertSame(2, $service->held($workspace->id));
        $this->assertSame(998, $service->available($workspace->id));
    }

    public function test_settle_skips_sent_campaign_while_messages_are_unsent(): void
    {
        $workspace = Workspace::factory()->create();
        $this->loginUser($workspace->owner);
        $service = app(CreditService::class);
        $this->assignCredits($service, $workspace->id, 1000);

        $campaign = $this->createCampaign($workspace->id, CampaignStatus::STATUS_SENT);
        $service->reserve($workspace->id, $campaign->id, 2);
        $this->createUnsentMessage($campaign);

        $this->assertSame(0, $service->settleDueHolds());
        $this->assertSame(1000, $service->balance($workspace->id));
        $this->assertSame(2, $service->held($workspace->id));
        $this->assertSame(998, $service->available($workspace->id));
        $this->assertSame(
            CreditHold::STATUS_ACTIVE,
            CreditHold::query()->where('campaign_id', $campaign->id)->value('status')
        );
    }

    public function test_settle_debits_ledger_after_all_messages_are_sent(): void
    {
        $workspace = Workspace::factory()->create();
        $this->loginUser($workspace->owner);
        $service = app(CreditService::class);
        $this->assignCredits($service, $workspace->id, 1000);

        $campaign = $this->createCampaign($workspace->id, CampaignStatus::STATUS_SENT);
        $service->reserve($workspace->id, $campaign->id, 2);
        $first = $this->createUnsentMessage($campaign);
        $second = $this->createUnsentMessage($campaign);

        $this->assertSame(0, $service->settleDueHolds());

        $first->update(['sent_at' => now()]);
        $this->assertSame(2, $service->held($workspace->id));
        $this->assertSame(998, $service->available($workspace->id));
        $this->assertSame(0, $service->settleDueHolds());

        $second->update(['sent_at' => now()]);

        $this->assertSame(998, $service->balance($workspace->id));
        $this->assertSame(0, $service->held($workspace->id));
        $this->assertSame(998, $service->available($workspace->id));
        $this->assertSame(
            CreditHold::STATUS_SETTLED,
            CreditHold::query()->where('campaign_id', $campaign->id)->value('status')
        );
        $this->assertSame(-2, (int) CreditLedger::query()
            ->where('workspace_id', $workspace->id)
            ->where('type', CreditLedger::TYPE_CONSUME)
            ->sum('amount'));
    }

    public function test_cancelled_campaign_settles_even_with_unsent_messages(): void
    {
        $workspace = Workspace::factory()->create();
        $this->loginUser($workspace->owner);
        $service = app(CreditService::class);
        $this->assignCredits($service, $workspace->id, 1000);

        $campaign = $this->createCampaign($workspace->id, CampaignStatus::STATUS_CANCELLED);
        $service->reserve($workspace->id, $campaign->id, 2);
        $service->recordConsumption($campaign->id);
        $this->createUnsentMessage($campaign);

        $this->assertSame(1, $service->settleDueHolds());
        $this->assertSame(999, $service->balance($workspace->id));
        $this->assertSame(0, $service->held($workspace->id));
    }

    private function assignCredits(CreditService $service, int $workspaceId, int $credits): void
    {
        $package = CreditPackage::query()->firstOrCreate(
            ['credits' => $credits],
            [
                'price_cents' => 5000,
                'is_active' => true,
                'sort_order' => 1,
            ]
        );
        $service->assignPackage($workspaceId, $package);
    }

    private function createCampaign(int $workspaceId, int $statusId): Campaign
    {
        return Campaign::query()->create([
            'workspace_id' => $workspaceId,
            'name' => 'Credit test campaign',
            'status_id' => $statusId,
            'subject' => 'Hello',
            'content' => 'Body',
            'from_name' => 'Test',
            'from_email' => 'test@example.com',
            'is_open_tracking' => true,
            'is_click_tracking' => true,
            'send_to_all' => true,
            'save_as_draft' => false,
        ]);
    }

    private function createUnsentMessage(Campaign $campaign): Message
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
}
