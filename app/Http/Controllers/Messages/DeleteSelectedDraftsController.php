<?php

declare(strict_types=1);

namespace App\Http\Controllers\Messages;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Sendportal\Base\Facades\Sendportal;
use Sendportal\Base\Models\Message;
use Sendportal\Base\Repositories\Messages\MessageTenantRepositoryInterface;

class DeleteSelectedDraftsController extends Controller
{
    public function __construct(private readonly MessageTenantRepositoryInterface $messages)
    {
    }

    public function __invoke(Request $request): RedirectResponse
    {
        $ids = collect($request->input('messages', []))
            ->filter(fn ($id) => is_numeric($id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($ids === []) {
            return redirect()->back()->withErrors(__('No messages selected'));
        }

        $workspaceId = (int) Sendportal::currentWorkspaceId();

        $drafts = $this->messages
            ->getWhereIn($workspaceId, $ids)
            ->filter(fn (Message $message) => $message->sent_at === null);

        if ($drafts->isEmpty()) {
            return redirect()->back()->withErrors(__('A sent message cannot be deleted'));
        }

        $drafts->each(function (Message $message) use ($workspaceId): void {
            $this->messages->destroy($workspaceId, $message->id);
        });

        return redirect()->route('sendportal.messages.draft')->with(
            'success',
            __('The selected draft messages were deleted')
        );
    }
}
