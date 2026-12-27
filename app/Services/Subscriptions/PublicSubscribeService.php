<?php

declare(strict_types=1);

namespace App\Services\Subscriptions;

use App\Models\Workspace;
use App\Services\Subscribers\ImportSubscriberService;
use Sendportal\Base\Models\Tag;
use Sendportal\Base\Repositories\TagTenantRepository;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Public website signup into one workspace tag (SendPortal's list equivalent).
 */
class PublicSubscribeService
{
    public function __construct(
        private readonly ImportSubscriberService $import,
        private readonly TagTenantRepository $tags,
    ) {
    }

    public function subscribe(string $email, ?string $firstName, ?string $lastName, ?string $workspaceToken = null): void
    {
        $workspace = $this->workspace($workspaceToken);
        $tag = $this->tagFor($workspace->id);

        $data = [
            'email' => $email,
            'tags' => [$tag->id],
        ];

        if ($firstName !== null && $firstName !== '') {
            $data['first_name'] = $firstName;
        }

        if ($lastName !== null && $lastName !== '') {
            $data['last_name'] = $lastName;
        }

        $this->import->import($workspace->id, $data);
    }

    public function workspace(?string $token = null): Workspace
    {
        if ($token !== null && $token !== '') {
            $workspace = Workspace::query()->where('signup_token', $token)->first();

            if (! $workspace) {
                throw new NotFoundHttpException();
            }

            return $workspace;
        }

        $name = trim((string) config('sendportal-host.public_subscribe.workspace_name', ''));

        if ($name === '') {
            throw new NotFoundHttpException();
        }

        $workspace = Workspace::query()->where('name', $name)->orderBy('id')->first();

        if (! $workspace) {
            throw new NotFoundHttpException();
        }

        return $workspace;
    }

    public function embedSnippet(Workspace $workspace): string
    {
        $workspace->ensureSignupToken();

        return trim(view('subscriptions.embed-form', [
            'endpoint' => url('/subscribe/embed'),
            'token' => $workspace->signup_token,
        ])->render());
    }

    public function tagFor(int $workspaceId): Tag
    {
        $name = trim((string) config('sendportal-host.public_subscribe.tag_name', ''));

        if ($name === '') {
            throw new NotFoundHttpException();
        }

        $existing = Tag::query()
            ->where('workspace_id', $workspaceId)
            ->where('name', $name)
            ->first();

        if ($existing) {
            return $existing;
        }

        return $this->tags->store($workspaceId, ['name' => $name]);
    }
}
