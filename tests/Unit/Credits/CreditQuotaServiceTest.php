<?php

declare(strict_types=1);

namespace Tests\Unit\Credits;

use App\Credits\Models\CreditPackage;
use App\Credits\Services\CreditQuotaService;
use App\Credits\Services\CreditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Sendportal\Base\Models\Campaign;
use Sendportal\Base\Models\CampaignStatus;
use Sendportal\Base\Models\EmailService;
use Sendportal\Base\Models\EmailServiceType;
use Tests\TestCase;

class CreditQuotaServiceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function exceeds_quota_when_recipients_outnumber_available_credits(): void
    {
        [$workspace, $user] = $this->createUserAndWorkspace();
        $this->loginUser($user);

        $credits = app(CreditService::class);
        $package = CreditPackage::query()->firstOrCreate(
            ['credits' => 1],
            [
                'price_cents' => 5000,
                'is_active' => true,
                'sort_order' => 1,
            ]
        );
        $credits->assignPackage($workspace->id, $package);

        $emailService = EmailService::factory()->create([
            'workspace_id' => $workspace->id,
            'type_id' => EmailServiceType::SMTP,
        ]);

        $quota = app(CreditQuotaService::class);

        $this->assertTrue($quota->exceedsQuota($emailService, 2));
        $this->assertFalse($quota->exceedsQuota($emailService, 1));
    }

    #[Test]
    public function exceeds_quota_while_an_unsettled_sent_hold_still_reserves_credits(): void
    {
        [$workspace, $user] = $this->createUserAndWorkspace();
        $this->loginUser($user);

        $credits = app(CreditService::class);
        $package = CreditPackage::query()->firstOrCreate(
            ['credits' => 3],
            [
                'price_cents' => 5000,
                'is_active' => true,
                'sort_order' => 1,
            ]
        );
        $credits->assignPackage($workspace->id, $package);

        $campaign = Campaign::query()->create([
            'workspace_id' => $workspace->id,
            'name' => 'Held mailing',
            'status_id' => CampaignStatus::STATUS_SENT,
            'subject' => 'Hello',
            'content' => 'Body',
            'from_name' => 'Test',
            'from_email' => 'test@example.com',
            'is_open_tracking' => true,
            'is_click_tracking' => true,
            'send_to_all' => true,
            'save_as_draft' => true,
        ]);
        $credits->reserve($workspace->id, $campaign->id, 3);

        $emailService = EmailService::factory()->create([
            'workspace_id' => $workspace->id,
            'type_id' => EmailServiceType::SMTP,
        ]);

        $quota = app(CreditQuotaService::class);

        $this->assertTrue($quota->exceedsQuota($emailService, 1));
        $this->assertSame(0, $credits->available($workspace->id));
    }
}
