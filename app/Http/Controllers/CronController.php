<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Credits\Services\CreditService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Sendportal\Base\Models\Campaign;
use Sendportal\Base\Models\Message;
use Sendportal\Base\Services\Messages\DispatchMessage;
use Throwable;

/**
 * Secret HTTP cron for hosts without crontab (e.g. one.com + cron-job.org).
 */
class CronController extends Controller
{
    private const PENDING_MESSAGE_LIMIT = 200;

    public function __invoke(Request $request, ?string $token = null): Response
    {
        $secret = (string) config('sendportal-host.cron_secret', '');
        $provided = (string) ($token ?? $request->query('token', ''));

        if ($secret === '' || $provided === '' || strlen($provided) !== strlen($secret) || ! hash_equals($secret, $provided)) {
            abort(404);
        }

        Artisan::call('schedule:run');
        Artisan::call('sp:campaigns:dispatch');
        $this->sendPendingCampaignMessages();
        $this->drainMessageDispatchQueue();
        $this->settleCreditsAfterSend();

        return response('ok', 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * CompleteCampaign marks the campaign sent before queued MessageDispatchHandler
     * jobs run. HTTP Artisan::call('queue:work') does not reliably process those
     * jobs on FPM, so Send automatically rows (queued_at null) are sent inline.
     * Queue draft sets queued_at and must stay a real draft until the operator
     * sends from Messages.
     */
    private function sendPendingCampaignMessages(): void
    {
        $dispatch = app(DispatchMessage::class);

        Message::query()
            ->whereNull('sent_at')
            ->whereNull('queued_at')
            ->where('source_type', Campaign::class)
            ->orderBy('id')
            ->limit(self::PENDING_MESSAGE_LIMIT)
            ->get()
            ->each(function (Message $message) use ($dispatch): void {
                try {
                    $dispatch->handle($message);
                } catch (Throwable $exception) {
                    report($exception);
                }
            });
    }

    private function drainMessageDispatchQueue(): void
    {
        try {
            Artisan::call('queue:work', [
                '--queue' => 'sendportal-message-dispatch,default',
                '--stop-when-empty' => true,
                '--max-time' => 50,
                '--sleep' => 0,
            ]);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * schedule:run settles holds before sendPending on this same request.
     * After sent_at is set, debit the ledger so Available stays down.
     */
    private function settleCreditsAfterSend(): void
    {
        try {
            app(CreditService::class)->settleDueHolds();
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
