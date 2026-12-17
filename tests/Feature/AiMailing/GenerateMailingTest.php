<?php

declare(strict_types=1);

namespace Tests\Feature\AiMailing;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GenerateMailingTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function guests_cannot_generate_mailing(): void
    {
        $response = $this->postJson(route('ai-mailing.generate'), [
            'brief' => 'Spring sale newsletter for outdoor gear customers.',
        ]);

        $response->assertUnauthorized();
    }

    #[Test]
    public function authenticated_user_gets_html_from_claude(): void
    {
        config([
            'services.anthropic.api_key' => 'test-key-not-real',
            'services.anthropic.base_url' => 'https://api.anthropic.test',
            'services.anthropic.model' => 'claude-test',
        ]);

        Http::fake([
            'api.anthropic.test/*' => Http::response([
                'content' => [
                    [
                        'type' => 'text',
                        'text' => json_encode([
                            'subject' => 'Spring outdoor sale',
                            'html' => '<html><body><table><tr><td>Hello {{first_name}}</td></tr></table><a href="{{unsubscribe_url}}">Unsubscribe</a></body></html>',
                        ], JSON_THROW_ON_ERROR),
                    ],
                ],
            ], 200),
        ]);

        $user = $this->createUserWithWorkspace();
        $this->loginUser($user);

        $response = $this->postJson(route('ai-mailing.generate'), [
            'brief' => 'Spring sale newsletter for outdoor gear customers with 20% off.',
            'tone' => 'friendly',
            'language' => 'en',
        ]);

        $response->assertOk();
        $response->assertJsonPath('subject', 'Spring outdoor sale');
        $this->assertStringContainsString('<table>', $response->json('html'));
        $this->assertStringContainsString('{{unsubscribe_url}}', $response->json('html'));
        $this->assertStringNotContainsString('<script', strtolower((string) $response->json('html')));

        Http::assertSent(function ($request) {
            return $request->hasHeader('x-api-key', 'test-key-not-real')
                && $request->url() === 'https://api.anthropic.test/v1/messages'
                && ($request['model'] ?? null) === 'claude-test';
        });
    }

    #[Test]
    public function missing_api_key_returns_helpful_error(): void
    {
        config(['services.anthropic.api_key' => '']);

        $user = $this->createUserWithWorkspace();
        $this->loginUser($user);

        $response = $this->postJson(route('ai-mailing.generate'), [
            'brief' => 'Spring sale newsletter for outdoor gear customers.',
        ]);

        $response->assertStatus(422);
        $response->assertJsonFragment([
            'message' => 'AI mailing is not configured. Set ANTHROPIC_API_KEY in your .env.',
        ]);
    }

    #[Test]
    public function brief_validation_requires_minimum_length(): void
    {
        config(['services.anthropic.api_key' => 'test-key-not-real']);

        $user = $this->createUserWithWorkspace();
        $this->loginUser($user);

        $response = $this->postJson(route('ai-mailing.generate'), [
            'brief' => 'too short',
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['brief']);
    }

    #[Test]
    public function script_tags_are_stripped_from_model_html(): void
    {
        config([
            'services.anthropic.api_key' => 'test-key-not-real',
            'services.anthropic.base_url' => 'https://api.anthropic.test',
        ]);

        Http::fake([
            'api.anthropic.test/*' => Http::response([
                'content' => [
                    [
                        'type' => 'text',
                        'text' => json_encode([
                            'subject' => 'Hi',
                            'html' => '<html><body><script>alert(1)</script><table><tr><td>Safe</td></tr></table></body></html>',
                        ], JSON_THROW_ON_ERROR),
                    ],
                ],
            ], 200),
        ]);

        $user = $this->createUserWithWorkspace();
        $this->loginUser($user);

        $response = $this->postJson(route('ai-mailing.generate'), [
            'brief' => 'A short promotional email about our spring sale event.',
        ]);

        $response->assertOk();
        $this->assertStringNotContainsString('<script', strtolower((string) $response->json('html')));
        $this->assertStringContainsString('Safe', $response->json('html'));
    }
}
