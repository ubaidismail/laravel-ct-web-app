<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class MarketingAiWriter
{
    /**
     * @return array{subject: string, html: string}
     */
    public function generateEmail(string $prompt): array
    {
        $prompt = trim($prompt);
        if ($prompt === '' || mb_strlen($prompt) > 2000) {
            throw ValidationException::withMessages([
                'prompt' => 'Enter an email brief of up to 2,000 characters.',
            ]);
        }

        $apiKey = config('services.marketing_ai.key');
        if (! is_string($apiKey) || trim($apiKey) === '') {
            throw new RuntimeException('Hugging Face AI is not configured. Set HUGGING_FACE_API to enable email writing.');
        }

        $response = Http::acceptJson()
            ->withToken($apiKey)
            ->timeout(45)
            ->post(config('services.marketing_ai.endpoint'), [
                'model' => config('services.marketing_ai.model'),
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => 'Write concise, useful marketing emails. Return only a JSON object with string fields "subject" and "html". The html field must contain an email body fragment, not a full document. Do not include scripts, forms, or code fences.',
                    ],
                    [
                        'role' => 'user',
                        'content' => $prompt,
                    ],
                ],
                'temperature' => 0.7,
                'max_tokens' => 1800,
            ])
            ->throw();

        $content = $response->json('choices.0.message.content');
        if (! is_string($content) || trim($content) === '') {
            throw new RuntimeException('The AI provider returned an empty email draft.');
        }

        $content = preg_replace('/<think>.*?<\/think>/s', '', $content) ?? $content;
        $content = trim($content);
        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/is', $content, $matches)) {
            $content = trim($matches[1]);
        }

        $draft = json_decode($content, true);
        if (! is_array($draft) || ! is_string($draft['subject'] ?? null) || ! is_string($draft['html'] ?? null)) {
            throw new RuntimeException('The AI provider did not return a valid subject and email body.');
        }

        $subject = trim(strip_tags($draft['subject']));
        if ($subject === '' || mb_strlen($subject) > 255) {
            throw new RuntimeException('The AI provider returned an invalid email subject.');
        }

        $html = app(MarketingHtmlSanitizer::class)->sanitize($draft['html']);
        if (trim(strip_tags($html)) === '') {
            throw new RuntimeException('The AI provider returned an empty or unsafe email body.');
        }

        return [
            'subject' => $subject,
            'html' => $html,
        ];
    }
}
