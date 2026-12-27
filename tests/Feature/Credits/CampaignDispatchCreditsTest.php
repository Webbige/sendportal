<?php

declare(strict_types=1);

namespace Tests\Feature\Credits;

use App\Credits\Models\CreditPackage;
use App\Credits\Services\CreditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Sendportal\Base\Models\Campaign;
use Sendportal\Base\Models\CampaignStatus;
use Sendportal\Base\Models\EmailService;
use Sendportal\Base\Models\EmailServiceType;
use Sendportal\Base\Models\Subscriber;
use Tests\TestCase;

class CampaignDispatchCreditsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function send_is_blocked_when_recipients_exceed_available_credits(): void
    {
        [$workspace, $user] = $this->createUserAndWorkspace();
        $this->loginUser($user);

        $this->assignCredits($workspace->id, 1);
        $this->createSubscriber($workspace->id);
        $this->createSubscriber($workspace->id);

        $campaign = $this->createDraftCampaign($workspace->id);

        $response = $this->put(route('sendportal.campaigns.send', $campaign->id), [
            'recipients' => 'send_to_all',
            'behaviour' => 'auto',
        ]);

        $response->assertRedirect(route('sendportal.campaigns.edit', $campaign->id));
        $response->assertSessionHasErrors();
        $this->assertSame(CampaignStatus::STATUS_DRAFT, (int) $campaign->fresh()->status_id);
        $this->assertSame(1, app(CreditService::class)->available($workspace->id));
    }

    #[Test]
    public function send_is_allowed_when_credits_cover_recipients(): void
    {
        [$workspace, $user] = $this->createUserAndWorkspace();
        $this->loginUser($user);

        $this->assignCredits($workspace->id, 2);
        $this->createSubscriber($workspace->id);
        $this->createSubscriber($workspace->id);

        $campaign = $this->createDraftCampaign($workspace->id);

        $response = $this->put(route('sendportal.campaigns.send', $campaign->id), [
            'recipients' => 'send_to_all',
            'behaviour' => 'auto',
        ]);

        $response->assertRedirect(route('sendportal.campaigns.status', $campaign->id));
        $response->assertSessionHasNoErrors();
        $this->assertSame(CampaignStatus::STATUS_QUEUED, (int) $campaign->fresh()->status_id);
        $this->assertSame(0, app(CreditService::class)->available($workspace->id));
        $this->assertSame(2, app(CreditService::class)->held($workspace->id));
    }

    private function assignCredits(int $workspaceId, int $credits): void
    {
        $package = CreditPackage::query()->firstOrCreate(
            ['credits' => $credits],
            [
                'price_cents' => 5000,
                'is_active' => true,
                'sort_order' => 1,
            ]
        );
        app(CreditService::class)->assignPackage($workspaceId, $package);
    }

    private function createDraftCampaign(int $workspaceId): Campaign
    {
        $emailService = EmailService::factory()->create([
            'workspace_id' => $workspaceId,
            'type_id' => EmailServiceType::SMTP,
        ]);

        return Campaign::factory()->draft()->create([
            'workspace_id' => $workspaceId,
            'email_service_id' => $emailService->id,
            'send_to_all' => false,
            'content' => '<p>Body</p>',
        ]);
    }

    private function createSubscriber(int $workspaceId): Subscriber
    {
        return Subscriber::factory()->create([
            'workspace_id' => $workspaceId,
            'unsubscribed_at' => null,
            'unsubscribe_event_id' => null,
        ]);
    }
}
