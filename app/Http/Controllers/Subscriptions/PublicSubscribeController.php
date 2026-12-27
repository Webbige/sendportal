<?php

declare(strict_types=1);

namespace App\Http\Controllers\Subscriptions;

use App\Http\Controllers\Controller;
use App\Http\Requests\PublicSubscribeRequest;
use App\Services\Subscriptions\PublicSubscribeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PublicSubscribeController extends Controller
{
    public function __construct(
        private readonly PublicSubscribeService $subscribe,
    ) {
    }

    public function show(): View
    {
        $this->subscribe->workspace();

        return view('subscriptions.public-signup');
    }

    public function store(PublicSubscribeRequest $request): RedirectResponse
    {
        if (! $request->isHoneypot()) {
            $this->subscribe->subscribe(
                (string) $request->validated('email'),
                $request->validated('first_name'),
                $request->validated('last_name'),
            );
        }

        return redirect()
            ->route('public.subscribe')
            ->with('success', __('Bedankt, je bent ingeschreven.'));
    }
}
