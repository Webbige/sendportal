<?php

declare(strict_types=1);

namespace App\Services\AiMailing;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class ClaudeMailingGenerator
{
    /**
     * @param  array{brief: string, tone?: string|null, language?: string|null}  $input
     * @return array{subject: string, html: string}
     */
    public function generate(array $input): array
    {
        $apiKey = config('services.anthropic.api_key');

        if (! is_string($apiKey) || trim($apiKey) === '') {
            throw new RuntimeException(
                __('AI mailing is not configured. Set ANTHROPIC_API_KEY in your .env.')
            );
        }

        $brief = trim((string) ($input['brief'] ?? ''));
        $tone = trim((string) ($input['tone'] ?? ''));
        $language = trim((string) ($input['language'] ?? 'en'));

        if ($brief === '') {
            throw new RuntimeException(__('A brief is required.'));
        }

        $payload = [
            'model' => config('services.anthropic.model'),
            'max_tokens' => (int) config('services.anthropic.max_tokens', 4096),
            'system' => $this->systemPrompt(),
            'messages' => [
                [
                    'role' => 'user',
                    'content' => $this->userPrompt($brief, $tone, $language),
                ],
            ],
        ];

        $baseUrl = rtrim((string) config('services.anthropic.base_url'), '/');

        try {
            $response = Http::baseUrl($baseUrl)
                ->timeout((int) config('services.anthropic.timeout', 90))
                ->acceptJson()
                ->withHeaders([
                    'x-api-key' => $apiKey,
                    'anthropic-version' => (string) config('services.anthropic.version'),
                ])
                ->post('/v1/messages', $payload)
                ->throw();
        } catch (ConnectionException $e) {
            throw new RuntimeException(__('Could not reach Anthropic. Try again in a moment.'), 0, $e);
        } catch (RequestException $e) {
            $status = $e->response?->status();

            // Never surface the API key; keep error text short for the UI.
            if ($status === 401 || $status === 403) {
                throw new RuntimeException(__('Anthropic rejected the API key. Check ANTHROPIC_API_KEY.'), 0, $e);
            }

            if ($status === 429) {
                throw new RuntimeException(__('Anthropic rate limit hit. Wait a moment and try again.'), 0, $e);
            }

            report($e);

            throw new RuntimeException(
                __('Anthropic request failed (:status).', ['status' => $status ?? 'unknown']),
                0,
                $e
            );
        }

        $text = $this->extractText($response->json());
        $parsed = $this->parseJsonPayload($text);

        $html = $this->sanitizeEmailHtml((string) ($parsed['html'] ?? ''));
        $subject = trim((string) ($parsed['subject'] ?? ''));

        if ($html === '') {
            throw new RuntimeException(__('Claude returned empty HTML. Try a clearer brief.'));
        }

        if ($subject === '') {
            $subject = Str::limit(preg_replace('/\s+/', ' ', $brief) ?? 'Newsletter', 80);
        }

        return [
            'subject' => Str::limit($subject, 200, ''),
            'html' => $html,
        ];
    }

    private function systemPrompt(): string
    {
        return <<<'PROMPT'
You are an expert email marketing copywriter and HTML email developer for SendPortal.
Return ONLY valid JSON (no markdown fences) with exactly these keys:
- "subject": a concise email subject line
- "html": a complete email-safe HTML document

Email HTML rules:
- Table-based layout, max-width ~600px, centered
- Inline CSS only; no <script>, no <iframe>, no external stylesheets
- No forms, tracking pixels you invent, or remote JS
- Use web-safe fonts and solid colors suitable for email clients
- Include a simple footer with an unsubscribe link using the literal merge tag {{unsubscribe_url}}
- Optional personalization merge tags when natural: {{first_name}}, {{email}}
- Do not invent company facts beyond the brief
- Output must be ready to paste into an HTML email editor
PROMPT;
    }

    private function userPrompt(string $brief, string $tone, string $language): string
    {
        $languageLabel = match (strtolower($language)) {
            'nl', 'dutch', 'nederlands' => 'Dutch (Nederlands)',
            'en', 'english' => 'English',
            default => $language !== '' ? $language : 'English',
        };

        $toneLine = $tone !== ''
            ? "Tone: {$tone}."
            : 'Tone: clear, professional, and friendly.';

        return <<<PROMPT
Write a newsletter / promotional email from this brief.

Language for subject and body: {$languageLabel}.
{$toneLine}

Brief:
{$brief}
PROMPT;
    }

    /**
     * @param  mixed  $json
     */
    private function extractText($json): string
    {
        if (! is_array($json)) {
            return '';
        }

        $parts = $json['content'] ?? [];

        if (! is_array($parts)) {
            return '';
        }

        $chunks = [];

        foreach ($parts as $part) {
            if (is_array($part) && ($part['type'] ?? null) === 'text' && isset($part['text'])) {
                $chunks[] = (string) $part['text'];
            }
        }

        return trim(implode("\n", $chunks));
    }

    /**
     * @return array{subject?: string, html?: string}
     */
    private function parseJsonPayload(string $text): array
    {
        $candidate = trim($text);

        if (Str::startsWith($candidate, '```')) {
            $candidate = preg_replace('/^```(?:json)?\s*/i', '', $candidate) ?? $candidate;
            $candidate = preg_replace('/\s*```$/', '', $candidate) ?? $candidate;
            $candidate = trim($candidate);
        }

        $decoded = json_decode($candidate, true);

        if (is_array($decoded)) {
            return $decoded;
        }

        // Fallback: model returned raw HTML without JSON wrapper.
        if (stripos($candidate, '<html') !== false || stripos($candidate, '<table') !== false) {
            return [
                'subject' => '',
                'html' => $candidate,
            ];
        }

        throw new RuntimeException(__('Could not parse Claude response. Try again.'));
    }

    private function sanitizeEmailHtml(string $html): string
    {
        $html = trim($html);

        if ($html === '') {
            return '';
        }

        // Strip executable / unsafe constructs while keeping email markup.
        $html = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $html) ?? $html;
        $html = preg_replace('#<iframe\b[^>]*>.*?</iframe>#is', '', $html) ?? $html;
        $html = preg_replace('#\son[a-z]+\s*=\s*(".*?"|\'.*?\'|[^\s>]+)#i', '', $html) ?? $html;
        $html = preg_replace('#javascript\s*:#i', '', $html) ?? $html;

        return trim($html);
    }
}
