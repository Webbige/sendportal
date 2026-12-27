<?php

declare(strict_types=1);

namespace App\Http\Controllers\Subscriptions;

use App\Http\Controllers\Controller;
use App\Http\Requests\EmbedSubscribeRequest;
use App\Http\Requests\PublicSubscribeRequest;
use App\Services\Subscriptions\PublicSubscribeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\View\View;

class PublicSubscribeController extends Controller
{
    public function __construct(
        private readonly PublicSubscribeService $subscribe,
    ) {
    }

    public function show(): View
    {
        $token = request('workspace');
        $this->subscribe->workspace(is_string($token) && $token !== '' ? $token : null);

        return view('subscriptions.public-signup');
    }

    public function store(PublicSubscribeRequest $request): RedirectResponse
    {
        if (! $request->isHoneypot()) {
            $this->subscribe->subscribe(
                (string) $request->validated('email'),
                $request->validated('first_name'),
                $request->validated('last_name'),
                $request->validated('workspace'),
            );
        }

        return redirect()
            ->route('public.subscribe')
            ->with('success', __('Bedankt, je bent ingeschreven.'));
    }

    public function embed(EmbedSubscribeRequest $request): JsonResponse|Response
    {
        if (! $request->isHoneypot()) {
            $this->subscribe->subscribe(
                (string) $request->validated('email'),
                $request->validated('first_name'),
                $request->validated('last_name'),
                (string) $request->validated('workspace'),
            );
        }

        $message = __('Bedankt, je bent ingeschreven.');

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json(['ok' => true, 'message' => $message]);
        }

        return response($message, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }
}
