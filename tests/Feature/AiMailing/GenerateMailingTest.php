<?php

declare(strict_types=1);

namespace Tests\Feature\AiMailing;

use App\AiMailing\Models\AiSkill;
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
            'services.anthropic.model' => 'claude-sonnet-5-5',
            'services.anthropic.version' => '2026-10-21',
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
            $data = $request->data();

            return $request->hasHeader('x-api-key', 'test-key-not-real')
                && $request->hasHeader('anthropic-version', '2026-10-21')
                && $request->url() === 'https://api.anthropic.test/v1/messages'
                && ($data['model'] ?? null) === 'claude-sonnet-5-5'
                && ! array_key_exists('container', $data)
                && ! array_key_exists('tools', $data);
        });
    }

    #[Test]
    public function retired_model_404_surfaces_anthropic_message(): void
    {
        config([
            'services.anthropic.api_key' => 'test-key-not-real',
            'services.anthropic.base_url' => 'https://api.anthropic.test',
            'services.anthropic.model' => 'claude-sonnet-4-5-20250929',
        ]);

        Http::fake([
            'api.anthropic.test/*' => Http::response([
                'type' => 'error',
                'error' => [
                    'type' => 'not_found_error',
                    'message' => 'model: claude-sonnet-4-5-20250929 was not found. It was retired on 2026-11-30.',
                ],
            ], 404),
        ]);

        $user = $this->createUserWithWorkspace();
        $this->loginUser($user);

        $response = $this->postJson(route('ai-mailing.generate'), [
            'brief' => 'Spring sale newsletter for outdoor gear customers with 20% off.',
        ]);

        $response->assertStatus(422);
        $this->assertStringContainsString('retired', (string) $response->json('message'));
    }

    #[Test]
    public function selected_skill_is_sent_via_container_and_code_execution(): void
    {
        config([
            'services.anthropic.api_key' => 'test-key-not-real',
            'services.anthropic.base_url' => 'https://api.anthropic.test',
            'services.anthropic.model' => 'claude-test',
            'services.anthropic.code_execution_tool' => 'code_execution_20250825',
        ]);

        $skill = AiSkill::query()->create([
            'name' => 'Wim skill',
            'anthropic_skill_id' => 'skill_01AbCdEfGhIjKlMnOpQrStUv',
            'version' => 'latest',
            'is_default' => true,
        ]);

        Http::fake([
            'api.anthropic.test/*' => Http::response([
                'content' => [
                    [
                        'type' => 'text',
                        'text' => json_encode([
                            'subject' => 'Skill subject',
                            'html' => '<html><body><table><tr><td>Skill HTML</td></tr></table></body></html>',
                        ], JSON_THROW_ON_ERROR),
                    ],
                ],
            ], 200),
        ]);

        $user = $this->createUserWithWorkspace();
        $this->loginUser($user);

        $response = $this->postJson(route('ai-mailing.generate'), [
            'brief' => 'Spring sale newsletter for outdoor gear customers with 20% off.',
            'language' => 'en',
            'skill_id' => $skill->id,
        ]);

        $response->assertOk();
        $response->assertJsonPath('subject', 'Skill subject');

        Http::assertSent(function ($request) {
            $data = $request->data();

            return $request->url() === 'https://api.anthropic.test/v1/messages'
                && ($data['container']['skills'][0]['type'] ?? null) === 'custom'
                && ($data['container']['skills'][0]['skill_id'] ?? null) === 'skill_01AbCdEfGhIjKlMnOpQrStUv'
                && ($data['container']['skills'][0]['version'] ?? null) === 'latest'
                && ($data['tools'][0]['type'] ?? null) === 'code_execution_20250825'
                && ($data['tools'][0]['name'] ?? null) === 'code_execution';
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

    #[Test]
    public function parser_accepts_markdown_fenced_json_with_prose(): void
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
                        'text' => "Here is the mailing:\n```json\n".json_encode([
                            'subject' => 'Fenced subject',
                            'html' => '<html><body><table><tr><td>Fenced</td></tr></table></body></html>',
                        ], JSON_THROW_ON_ERROR)."\n```\nDone.",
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
        $response->assertJsonPath('subject', 'Fenced subject');
        $this->assertStringContainsString('Fenced', $response->json('html'));
    }

    #[Test]
    public function parser_accepts_html_only_replies(): void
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
                        'text' => "Subject: Raw HTML mail\n\n```html\n<html><body><table><tr><td>Only HTML</td></tr></table><a href=\"{{unsubscribe_url}}\">U</a></body></html>\n```",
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
        $response->assertJsonPath('subject', 'Raw HTML mail');
        $this->assertStringContainsString('Only HTML', $response->json('html'));
    }

    #[Test]
    public function parser_accepts_embedded_json_in_prose(): void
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
                        'text' => 'Sure — {"subject":"Embedded","html":"<html><body><table><tr><td>Embed</td></tr></table></body></html>"} — enjoy!',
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
        $response->assertJsonPath('subject', 'Embedded');
        $this->assertStringContainsString('Embed', $response->json('html'));
    }
}
