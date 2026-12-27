<?php

declare(strict_types=1);

namespace Tests\Feature\Subscriptions;

use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Sendportal\Base\Models\Subscriber;
use Sendportal\Base\Models\UnsubscribeEventType;
use Sendportal\Base\Repositories\TagTenantRepository;
use Tests\TestCase;

class PublicSubscribeTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function guest_can_view_the_public_signup_form(): void
    {
        $this->doppiaWorkspace();

        $this->get(route('public.subscribe'))
            ->assertOk()
            ->assertSee('Nieuwsbrief', false)
            ->assertSee('E-mailadres', false);
    }

    #[Test]
    public function guest_is_added_to_the_websitebezoekers_tag_in_doppia_vu_only(): void
    {
        $doppia = $this->doppiaWorkspace();
        $cookies = Workspace::factory()->create(['name' => 'Cookies&Cloud']);

        $this->post(route('public.subscribe.store'), [
            'email' => 'visitor@example.com',
            'first_name' => 'Ann',
        ])
            ->assertRedirect(route('public.subscribe'));

        $this->assertDatabaseHas('sendportal_subscribers', [
            'workspace_id' => $doppia->id,
            'email' => 'visitor@example.com',
            'first_name' => 'Ann',
            'unsubscribed_at' => null,
        ]);
        $this->assertDatabaseMissing('sendportal_subscribers', [
            'workspace_id' => $cookies->id,
            'email' => 'visitor@example.com',
        ]);

        $subscriber = Subscriber::query()
            ->where('workspace_id', $doppia->id)
            ->where('email', 'visitor@example.com')
            ->first();

        $this->assertNotNull($subscriber);
        $this->assertTrue(
            $subscriber->tags()->where('name', 'Websitebezoekers')->exists()
        );
    }

    #[Test]
    public function existing_subscriber_keeps_other_tags_and_name(): void
    {
        [$workspace, $user] = $this->createUserAndWorkspace();
        $workspace->forceFill(['name' => 'Doppia Vu'])->save();
        $this->configureSignup();
        $this->loginUser($user);

        $existingTag = app(TagTenantRepository::class)->store($workspace->id, ['name' => 'Existing']);
        $subscriber = Subscriber::factory()->create([
            'workspace_id' => $workspace->id,
            'email' => 'already@example.com',
            'first_name' => 'Keep',
            'unsubscribed_at' => null,
        ]);
        $subscriber->tags()->attach($existingTag->id);
        auth()->logout();

        $this->post(route('public.subscribe.store'), [
            'email' => 'already@example.com',
        ])->assertRedirect(route('public.subscribe'));

        $subscriber->refresh()->load('tags');
        $this->assertSame('Keep', $subscriber->first_name);
        $this->assertEqualsCanonicalizing(
            ['Existing', 'Websitebezoekers'],
            $subscriber->tags->pluck('name')->all()
        );
    }

    #[Test]
    public function suppressed_subscriber_is_not_resubscribed(): void
    {
        [$workspace, $user] = $this->createUserAndWorkspace();
        $workspace->forceFill(['name' => 'Doppia Vu'])->save();
        $this->configureSignup();
        $this->loginUser($user);

        $subscriber = Subscriber::factory()->create([
            'workspace_id' => $workspace->id,
            'email' => 'gone@example.com',
            'unsubscribed_at' => now()->subDay(),
            'unsubscribe_event_id' => UnsubscribeEventType::BOUNCE,
        ]);
        auth()->logout();

        $this->post(route('public.subscribe.store'), [
            'email' => 'gone@example.com',
        ])->assertRedirect(route('public.subscribe'));

        $subscriber->refresh();
        $this->assertNotNull($subscriber->unsubscribed_at);
        $this->assertSame(UnsubscribeEventType::BOUNCE, (int) $subscriber->unsubscribe_event_id);
        $this->assertFalse($subscriber->tags()->where('name', 'Websitebezoekers')->exists());
    }

    #[Test]
    public function honeypot_submission_creates_no_subscriber(): void
    {
        $doppia = $this->doppiaWorkspace();

        $this->post(route('public.subscribe.store'), [
            'email' => 'bot@example.com',
            'company' => 'spam',
        ])->assertRedirect(route('public.subscribe'));

        $this->assertDatabaseMissing('sendportal_subscribers', [
            'workspace_id' => $doppia->id,
            'email' => 'bot@example.com',
        ]);
    }

    #[Test]
    public function invalid_email_is_rejected(): void
    {
        $this->doppiaWorkspace();

        $this->from(route('public.subscribe'))
            ->post(route('public.subscribe.store'), [
                'email' => 'not-an-email',
            ])
            ->assertRedirect(route('public.subscribe'))
            ->assertSessionHasErrors('email');
    }

    #[Test]
    public function missing_workspace_is_not_found(): void
    {
        config([
            'sendportal-host.public_subscribe.workspace_name' => 'Missing Workspace',
            'sendportal-host.public_subscribe.tag_name' => 'Websitebezoekers',
        ]);

        $this->get(route('public.subscribe'))->assertNotFound();
    }

    #[Test]
    public function embed_posts_into_the_token_workspace_only(): void
    {
        $doppia = $this->doppiaWorkspace();
        $cookies = Workspace::factory()->create(['name' => 'Cookies&Cloud']);

        $this->postJson(route('public.subscribe.embed'), [
            'workspace' => $cookies->signup_token,
            'email' => 'cookies-visitor@example.com',
        ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertDatabaseHas('sendportal_subscribers', [
            'workspace_id' => $cookies->id,
            'email' => 'cookies-visitor@example.com',
        ]);
        $this->assertDatabaseMissing('sendportal_subscribers', [
            'workspace_id' => $doppia->id,
            'email' => 'cookies-visitor@example.com',
        ]);
        $this->assertTrue(
            Subscriber::query()
                ->where('workspace_id', $cookies->id)
                ->where('email', 'cookies-visitor@example.com')
                ->first()
                ->tags()
                ->where('name', 'Websitebezoekers')
                ->exists()
        );
    }

    #[Test]
    public function embed_without_workspace_token_does_not_fall_back_to_doppia_vu(): void
    {
        $doppia = $this->doppiaWorkspace();

        $this->postJson(route('public.subscribe.embed'), [
            'email' => 'no-token@example.com',
        ])->assertStatus(422);

        $this->assertDatabaseMissing('sendportal_subscribers', [
            'workspace_id' => $doppia->id,
            'email' => 'no-token@example.com',
        ]);
    }

    #[Test]
    public function embed_with_unknown_token_is_not_found(): void
    {
        $doppia = $this->doppiaWorkspace();

        $this->postJson(route('public.subscribe.embed'), [
            'workspace' => str_repeat('a', 32),
            'email' => 'unknown-token@example.com',
        ])->assertNotFound();

        $this->assertDatabaseMissing('sendportal_subscribers', [
            'workspace_id' => $doppia->id,
            'email' => 'unknown-token@example.com',
        ]);
    }

    #[Test]
    public function embed_does_not_require_csrf_and_allows_cross_origin(): void
    {
        $doppia = $this->doppiaWorkspace();

        $this->withHeaders([
            'Origin' => 'https://www.doppiavu.be',
            'Accept' => 'application/json',
        ])->post(route('public.subscribe.embed'), [
            'workspace' => $doppia->signup_token,
            'email' => 'cors-visitor@example.com',
        ])
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', '*');
    }

    #[Test]
    public function hosted_page_uses_workspace_token_when_specified(): void
    {
        $this->doppiaWorkspace();
        $cookies = Workspace::factory()->create(['name' => 'Cookies&Cloud']);

        $this->post(route('public.subscribe.store'), [
            'workspace' => $cookies->signup_token,
            'email' => 'hosted-cookies@example.com',
        ])->assertRedirect(route('public.subscribe'));

        $this->assertDatabaseHas('sendportal_subscribers', [
            'workspace_id' => $cookies->id,
            'email' => 'hosted-cookies@example.com',
        ]);
        $this->assertDatabaseMissing('sendportal_subscribers', [
            'email' => 'hosted-cookies@example.com',
            'workspace_id' => Workspace::query()->where('name', 'Doppia Vu')->value('id'),
        ]);
    }

    #[Test]
    public function workspace_edit_shows_the_paste_snippet(): void
    {
        [$workspace, $user] = $this->createUserAndWorkspace();
        $this->loginUser($user);

        $this->get(route('workspaces.edit', $workspace))
            ->assertOk()
            ->assertSee('sendportal-signup', false)
            ->assertSee($workspace->fresh()->signup_token, false)
            ->assertSee('/subscribe/embed', false)
            ->assertSee('Plak dit formulier in de website van deze workspace', false)
            ->assertSee('lijst (tag) Websitebezoekers', false)
            ->assertSee('alleen voor Doppia Vu', false)
            ->assertDontSee('href="'.route('public.subscribe').'"', false);
    }

    #[Test]
    public function doppia_vu_edit_links_the_hosted_subscribe_page(): void
    {
        [$workspace, $user] = $this->createUserAndWorkspace();
        $workspace->forceFill(['name' => 'Doppia Vu'])->save();
        $this->configureSignup();
        $this->loginUser($user);

        $this->get(route('workspaces.edit', $workspace))
            ->assertOk()
            ->assertSee('href="'.route('public.subscribe').'"', false)
            ->assertSee('sendportal-signup', false);
    }

    private function doppiaWorkspace(): Workspace
    {
        $this->configureSignup();

        return Workspace::factory()->create(['name' => 'Doppia Vu']);
    }

    private function configureSignup(): void
    {
        config([
            'sendportal-host.public_subscribe.workspace_name' => 'Doppia Vu',
            'sendportal-host.public_subscribe.tag_name' => 'Websitebezoekers',
        ]);
    }
}
