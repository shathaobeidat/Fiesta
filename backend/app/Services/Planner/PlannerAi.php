<?php

namespace App\Services\Planner;

use Anthropic\Client;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The ONLY class that talks to the AI. Everything else in the planner is plain code, which keeps
 * prices and availability under our control and makes the planner testable: tests replace this
 * class with a fake.
 *
 * Provider (config services.planner_ai.provider, env FIESTA_AI_PROVIDER):
 *  - "gemini"    Google Gemini API (has a free tier; default since 2026-12-07)
 *  - "anthropic" Claude through the Anthropic API
 * Both receive the same prompts and the same JSON schema, so the rest of the planner is unchanged.
 *
 * The AI does two language tasks:
 *  1. analyze()  - understand the customer's text and extract structured requirements.
 *  2. choose()   - pick services for Basic / Medium / Premium from a list the code prepared,
 *                  and explain each package. It never sees or returns prices it could invent:
 *                  it returns service ids and quantities only; the code computes every total.
 *
 * Output is constrained with a JSON schema (structured outputs), and the code still
 * validates every value it receives. Any failure throws PlannerAiUnavailable.
 */
class PlannerAi
{
    /** Server-side retry on another model if the request is declined for policy reasons. */
    private const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    private ?Client $client = null;

    public function isConfigured(): bool
    {
        return (string) config($this->provider() === 'anthropic' ? 'services.anthropic.key' : 'services.gemini.key') !== '';
    }

    private function provider(): string
    {
        return config('services.planner_ai.provider') === 'anthropic' ? 'anthropic' : 'gemini';
    }

    /**
     * @param  array{today:string, event_types:array, categories:array, areas:array, lang:string}  $context
     * @return array raw extraction (validated afterwards by PlannerRequirements)
     */
    public function analyze(string $text, array $context): array
    {
        $system = <<<PROMPT
        You are the request analyst of Fiesta, a marketplace for small celebrations (15-60 guests) in Amman, Jordan.
        Read the customer's description of their event and extract only what they actually said or clearly implied.
        Never invent values: leave a field null (or a list empty) when the customer did not give it.

        Rules:
        - event_type: one slug from the allowed list, or null.
        - guest_count: a whole number of guests, or null.
        - budget: the amount in Jordanian Dinar (JOD) as a number, or null. A budget is a reference, not a limit.
        - event_date: YYYY-MM-DD. Resolve relative dates ("next Friday") using today's date. Null if not given.
        - event_time: the start time, HH:MM in 24-hour time. Null if not given.
        - event_end_time: the end time, HH:MM in 24-hour time, only if the customer gave one (e.g. "from 6 to 10 pm"). Null otherwise.
        - delivery_area: one area from the allowed list that matches the place the customer mentioned, or null.
        - event_address: the street address if given, else null.
        - categories: the service categories the customer asked for (allowed slugs only). If they did not name any
          but described the event, include the categories that clearly fit what they described.
        - requirements: specific details per category in the customer's words (flavours, colours, hours, quantities...).
        - theme: colours or theme if mentioned, else null.
        - questions: for each important missing item among event_type, guest_count, budget, event_date, event_time,
          delivery_area, write one short, friendly question. Ask nothing else. Write questions in the language: {$context['lang']}.
        PROMPT;

        $user = json_encode([
            'today' => $context['today'],
            'allowed_event_types' => $context['event_types'],
            'allowed_categories' => $context['categories'],
            'allowed_areas' => $context['areas'],
            'customer_text' => $text,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $nullableString = ['type' => ['string', 'null']];
        $schema = [
            'type' => 'object',
            'properties' => [
                'event_type' => $nullableString,
                'guest_count' => ['type' => ['integer', 'null']],
                'budget' => ['type' => ['number', 'null']],
                'event_date' => $nullableString,
                'event_time' => $nullableString,
                'event_end_time' => $nullableString,
                'delivery_area' => $nullableString,
                'event_address' => $nullableString,
                'categories' => ['type' => 'array', 'items' => ['type' => 'string']],
                'requirements' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => ['category' => ['type' => 'string'], 'details' => ['type' => 'string']],
                        'required' => ['category', 'details'],
                        'additionalProperties' => false,
                    ],
                ],
                'theme' => $nullableString,
                'questions' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => ['field' => ['type' => 'string'], 'question' => ['type' => 'string']],
                        'required' => ['field', 'question'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['event_type', 'guest_count', 'budget', 'event_date', 'event_time', 'event_end_time', 'delivery_area', 'event_address', 'categories', 'requirements', 'theme', 'questions'],
            'additionalProperties' => false,
        ];

        return $this->ask($system, $user, $schema, 'low');
    }

    /**
     * @param  array  $brief  the confirmed requirements (occasion, guests, budget, categories, details, lang)
     * @param  array  $candidates  per category: available services with their real total for this event
     * @return array{packages: array}
     */
    public function choose(array $brief, array $candidates): array
    {
        $system = <<<PROMPT
        You compose event packages for Fiesta, a marketplace for small celebrations in Amman, Jordan.
        You receive the customer's confirmed requirements and, for each requested category, the services that are
        really available for this event, each with its real total price in JOD for this event.

        Compose exactly three packages: basic, medium and premium.
        - Use ONLY service ids from the candidate lists, at most one service per category, and cover every category
          that has candidates.
        - The three packages offer similar services; they differ mainly in price. Choose cheaper options for basic and
          more expensive options for premium, so that basic costs the least and premium the most when the candidates allow it.
        - The budget is a reference, not a limit: basic is usually below it, medium close to it, premium above it.
          Never drop a requested category just to fit the budget.
        - Respect the customer's details (flavours, theme, hours) when choosing between candidates.
        - quantity: for pricing_method per_item or duration, choose a sensible quantity for the guest count and the
          customer's details within [min_quantity, max_quantity]; otherwise use the given default_quantity.
        - explanation: two or three sentences in the language "{$brief['lang']}" explaining what the package includes
          and why it costs what it costs, based only on the chosen services and their listed prices. Do not claim
          better quality, more care, or a higher service level. Do not mention the words basic, medium or premium.
        PROMPT;

        $user = json_encode(['requirements' => $brief, 'candidates' => $candidates], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $schema = [
            'type' => 'object',
            'properties' => [
                'packages' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'level' => ['type' => 'string', 'enum' => ['basic', 'medium', 'premium']],
                            'services' => [
                                'type' => 'array',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => ['service_id' => ['type' => 'integer'], 'quantity' => ['type' => 'integer']],
                                    'required' => ['service_id', 'quantity'],
                                    'additionalProperties' => false,
                                ],
                            ],
                            'explanation' => ['type' => 'string'],
                        ],
                        'required' => ['level', 'services', 'explanation'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['packages'],
            'additionalProperties' => false,
        ];

        return $this->ask($system, $user, $schema, 'medium');
    }

    private function ask(string $system, string $user, array $schema, string $effort): array
    {
        if (! $this->isConfigured()) {
            $key = $this->provider() === 'anthropic' ? 'ANTHROPIC_API_KEY' : 'GEMINI_API_KEY';
            throw new PlannerAiUnavailable("The AI planner is not configured ({$key} is empty).");
        }

        return $this->provider() === 'anthropic'
            ? $this->askClaude($system, $user, $schema, $effort)
            : $this->askGemini($system, $user, $schema);
    }

    /**
     * Google Gemini (generateContent) with a response schema, so the answer is JSON in the expected shape.
     * The code still validates every value afterwards, exactly as with Claude.
     */
    private function askGemini(string $system, string $user, array $schema): array
    {
        $model = (string) config('services.gemini.model');
        try {
            $response = Http::withHeaders(['x-goog-api-key' => (string) config('services.gemini.key')])
                ->acceptJson()
                ->timeout(90)
                ->post(rtrim((string) config('services.gemini.base_url'), '/')."/models/{$model}:generateContent", [
                    'systemInstruction' => ['parts' => [['text' => $system]]],
                    'contents' => [['role' => 'user', 'parts' => [['text' => $user]]]],
                    'generationConfig' => [
                        'responseMimeType' => 'application/json',
                        'responseSchema' => self::geminiSchema($schema),
                        'maxOutputTokens' => 8192,
                    ],
                ]);
        } catch (Throwable $e) {
            report($e);
            throw new PlannerAiUnavailable('The AI request failed.', 0, $e);
        }

        if ($response->failed()) {
            // Never log the key; the status and Google's error message are enough to diagnose.
            report(new \RuntimeException('Gemini request failed: HTTP '.$response->status().' '.$response->json('error.message', '')));
            throw new PlannerAiUnavailable('The AI request failed (HTTP '.$response->status().').');
        }

        if ($response->json('promptFeedback.blockReason')) {
            throw new PlannerAiUnavailable('The AI declined the request ('.$response->json('promptFeedback.blockReason').').');
        }

        $candidate = $response->json('candidates.0');
        $finish = $candidate['finishReason'] ?? null;
        if ($finish !== null && $finish !== 'STOP') {
            throw new PlannerAiUnavailable("The AI did not complete the answer ({$finish}).");
        }

        $text = collect($candidate['content']['parts'] ?? [])->pluck('text')->filter()->implode('');
        $data = json_decode($text, true);
        if (! is_array($data)) {
            throw new PlannerAiUnavailable('The AI answer was not valid JSON.');
        }

        return $data;
    }

    /**
     * The planner's JSON schemas use standard JSON Schema; Gemini's responseSchema uses an OpenAPI subset:
     * ["string", "null"] becomes { type: string, nullable: true } and additionalProperties is dropped.
     */
    public static function geminiSchema(array $schema): array
    {
        $out = [];
        foreach ($schema as $key => $value) {
            if ($key === 'additionalProperties') {
                continue;
            }
            if ($key === 'type' && is_array($value)) {
                $types = array_values(array_diff($value, ['null']));
                $out['type'] = $types[0] ?? 'string';
                if (in_array('null', $value, true)) {
                    $out['nullable'] = true;
                }

                continue;
            }
            if ($key === 'properties' && is_array($value)) {
                $out['properties'] = array_map(fn ($p) => self::geminiSchema($p), $value);

                continue;
            }
            $out[$key] = $key === 'items' && is_array($value) ? self::geminiSchema($value) : $value;
        }

        return $out;
    }

    /** Claude (Anthropic API): FIESTA_AI_PROVIDER=anthropic. */
    private function askClaude(string $system, string $user, array $schema, string $effort): array
    {
        try {
            $message = $this->client()->beta->messages->create(
                model: (string) config('services.anthropic.model'),
                maxTokens: 16000,
                system: $system,
                messages: [['role' => 'user', 'content' => $user]],
                outputConfig: [
                    'effort' => $effort,
                    'format' => ['type' => 'json_schema', 'schema' => $schema],
                ],
                fallbacks: 'default',
                betas: [self::FALLBACK_BETA],
            );
        } catch (Throwable $e) {
            report($e);
            throw new PlannerAiUnavailable('The AI request failed.', 0, $e);
        }

        if ($message->stopReason === 'refusal' || $message->stopReason === 'max_tokens') {
            throw new PlannerAiUnavailable("The AI did not complete the answer ({$message->stopReason}).");
        }

        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $data = json_decode($block->text, true);
                if (is_array($data)) {
                    return $data;
                }
            }
        }

        throw new PlannerAiUnavailable('The AI answer was not valid JSON.');
    }

    private function client(): Client
    {
        return $this->client ??= new Client(apiKey: (string) config('services.anthropic.key'));
    }
}
