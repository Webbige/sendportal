<?php

declare(strict_types=1);

namespace Tests\Feature\Cron;

use App\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Console\Kernel as ConsoleKernelContract;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use Sendportal\Base\Console\Commands\CampaignDispatchCommand;
use Tests\TestCase;

class CronEndpointTest extends TestCase
{
    private const SECRET = 'test-cron-secret-value';

    public function setUp(): void
    {
        parent::setUp();

        config(['sendportal-host.cron_secret' => self::SECRET]);
        config(['queue.default' => 'sync']);
    }

    #[Test]
    public function missing_token_returns_not_found(): void
    {
        $this->get('/cron')->assertNotFound();
        $this->get('/cron?token=')->assertNotFound();
    }

    #[Test]
    public function wrong_token_returns_not_found(): void
    {
        $this->get('/cron/wrong-token')->assertNotFound();
        $this->get('/cron?token=wrong-token')->assertNotFound();
    }

    #[Test]
    public function empty_configured_secret_returns_not_found(): void
    {
        config(['sendportal-host.cron_secret' => '']);

        $this->get('/cron/'.self::SECRET)->assertNotFound();
    }

    #[Test]
    public function missing_token_does_not_run_artisan(): void
    {
        $artisan = Artisan::partialMock();
        $artisan->shouldReceive('call')->never();

        $this->get('/cron')->assertNotFound();
    }

    #[Test]
    public function valid_path_token_runs_schedule_and_campaign_dispatch_then_returns_ok(): void
    {
        $this->expectSyncCronArtisanCalls();

        $response = $this->get('/cron/'.self::SECRET);

        $response->assertOk();
        $this->assertSame('ok', $response->getContent());
        $response->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
    }

    #[Test]
    public function valid_query_token_returns_ok(): void
    {
        $this->expectSyncCronArtisanCalls();

        $response = $this->get('/cron?token='.self::SECRET);

        $response->assertOk();
        $this->assertSame('ok', $response->getContent());
    }

    #[Test]
    public function valid_head_request_returns_ok(): void
    {
        $this->expectSyncCronArtisanCalls();

        $this->call('HEAD', '/cron/'.self::SECRET)->assertOk();
    }

    #[Test]
    public function guest_can_hit_cron_without_login(): void
    {
        $this->expectSyncCronArtisanCalls();

        $this->get('/cron/'.self::SECRET)->assertOk();
    }

    #[Test]
    public function sync_queue_does_not_start_a_worker(): void
    {
        $artisan = Artisan::partialMock();
        $artisan->shouldReceive('call')->once()->ordered()->with('schedule:run')->andReturn(0);
        $artisan->shouldReceive('call')->once()->ordered()->with('sp:campaigns:dispatch')->andReturn(0);
        $artisan->shouldReceive('call')->with('queue:work', \Mockery::any())->never();

        $this->get('/cron/'.self::SECRET)->assertOk();
    }

    #[Test]
    public function campaign_dispatch_command_is_registered_on_the_app_kernel(): void
    {
        $kernel = $this->app->make(ConsoleKernelContract::class);
        $this->assertInstanceOf(ConsoleKernel::class, $kernel);

        $property = new ReflectionProperty(ConsoleKernel::class, 'commands');
        $property->setAccessible(true);

        $this->assertContains(CampaignDispatchCommand::class, $property->getValue($kernel));
    }

    #[Test]
    public function valid_token_runs_real_artisan_commands_and_returns_ok(): void
    {
        $response = $this->get('/cron/'.self::SECRET);

        $response->assertOk();
        $this->assertSame('ok', $response->getContent());
        $response->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
    }

    #[Test]
    public function async_queue_drains_message_dispatch_queue(): void
    {
        config(['queue.default' => 'database']);

        $artisan = Artisan::partialMock();
        $artisan->shouldReceive('call')->once()->ordered()->with('schedule:run')->andReturn(0);
        $artisan->shouldReceive('call')->once()->ordered()->with('sp:campaigns:dispatch')->andReturn(0);
        $artisan->shouldReceive('call')->once()->ordered()->with('queue:work', [
            '--queue' => 'sendportal-message-dispatch',
            '--stop-when-empty' => true,
            '--max-time' => 50,
        ])->andReturn(0);

        $response = $this->get('/cron/'.self::SECRET);

        $response->assertOk();
        $this->assertSame('ok', $response->getContent());
    }

    private function expectSyncCronArtisanCalls(): void
    {
        $artisan = Artisan::partialMock();

        $artisan->shouldReceive('call')
            ->once()
            ->ordered()
            ->with('schedule:run')
            ->andReturn(0);

        $artisan->shouldReceive('call')
            ->once()
            ->ordered()
            ->with('sp:campaigns:dispatch')
            ->andReturn(0);
    }
}
