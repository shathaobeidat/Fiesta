<?php

namespace Tests\Unit;

use App\Services\Planner\PlannerAi;
use App\Services\Planner\PlannerAiUnavailable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The planner talks to Google Gemini by default; Gemini is faked here, so no key or cost is involved. */
class PlannerAiGeminiTest extends TestCase
{
    private function context(): array
    {
        return ['today' => '2026-12-07', 'event_types' => ['birthday'], 'categories' => ['sweets'], 'areas' => ['Abdoun'], 'lang' => 'en'];
    }

    private function answer(array $data, string $finish = 'STOP'): array
    {
        return ['candidates' => [['finishReason' => $finish, 'content' => ['role' => 'model', 'parts' => [['text' => json_encode($data)]]]]]];
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.planner_ai.provider' => 'gemini', 'services.gemini.key' => 'fake-gemini-key', 'services.gemini.model' => 'gemini-2.5-flash']);
    }

    public function test_it_sends_a_json_schema_request_and_returns_the_answer(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->answer(['event_type' => 'birthday', 'guest_count' => 20]))]);

        $data = app(PlannerAi::class)->analyze('A birthday for 20 guests', $this->context());

        $this->assertSame('birthday', $data['event_type']);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent'
            && $r->hasHeader('x-goog-api-key', 'fake-gemini-key')
            && $r['generationConfig']['responseMimeType'] === 'application/json'
            && isset($r['generationConfig']['responseSchema']['properties']['event_type'])
            && str_contains($r['contents'][0]['parts'][0]['text'], 'A birthday for 20 guests'));
    }

    public function test_the_schema_is_converted_to_geminis_format(): void
    {
        $converted = PlannerAi::geminiSchema([
            'type' => 'object',
            'properties' => ['date' => ['type' => ['string', 'null']], 'list' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']], 'additionalProperties' => false]]],
            'required' => ['date', 'list'],
            'additionalProperties' => false,
        ]);

        $this->assertSame(['type' => 'string', 'nullable' => true], $converted['properties']['date']);
        $this->assertArrayNotHasKey('additionalProperties', $converted);
        $this->assertArrayNotHasKey('additionalProperties', $converted['properties']['list']['items']);
        $this->assertSame(['date', 'list'], $converted['required']);
    }

    public function test_errors_blocks_and_cut_answers_make_the_planner_fall_back(): void
    {
        $ai = app(PlannerAi::class);

        foreach ([
            Http::response(['error' => ['message' => 'API key not valid']], 400),
            Http::response(['error' => ['message' => 'Quota exceeded']], 429),
            Http::response(['promptFeedback' => ['blockReason' => 'SAFETY']]),
            Http::response($this->answer([], 'MAX_TOKENS')),
        ] as $reply) {
            Http::fake(['generativelanguage.googleapis.com/*' => $reply]);
            try {
                $ai->analyze('A birthday', $this->context());
                $this->fail('PlannerAiUnavailable was expected.');
            } catch (PlannerAiUnavailable) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_without_a_key_it_is_not_configured(): void
    {
        config(['services.gemini.key' => '']);
        $this->assertFalse(app(PlannerAi::class)->isConfigured());

        config(['services.planner_ai.provider' => 'anthropic', 'services.anthropic.key' => 'x']);
        $this->assertTrue(app(PlannerAi::class)->isConfigured());
    }
}
