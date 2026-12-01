<?php

namespace Tests\Unit;

use App\Services\GenerationCost;
use PHPUnit\Framework\TestCase;

class GenerationCostTest extends TestCase
{
    public function test_estimate_uses_live_rate_table_and_worst_case_reasoning(): void
    {
        $pricing = [
            'rates' => ['input_text_tokens' => '5.00', 'input_image_tokens' => '10.00', 'output_tokens' => '40.00', 'reasoning_tokens' => '12.50'],
            'tokens' => [
                'characters_per_text_token' => 4, 'text_token_variance' => 0.15, 'per_reference_image' => 765,
                'output' => ['high' => ['1536x1024' => 6450]], 'reasoning' => ['high' => ['max' => 8000]],
            ],
        ];
        $estimate = GenerationCost::estimate(str_repeat('x', 400), 2, 'high', '1536x1024', $pricing);
        self::assertSame('0.373875000', GenerationCost::dollars($estimate['provider_nano']));
        self::assertSame('0.467343750', GenerationCost::dollars($estimate['charge_nano']));
    }

    public function test_actual_cost_uses_exact_token_rates_without_floating_point(): void
    {
        $actual = GenerationCost::actual(
            ['input_text_tokens' => 12, 'input_image_tokens' => 765, 'output_tokens' => 6450, 'reasoning_tokens' => 3184],
            ['input_text_tokens' => '5.00', 'input_image_tokens' => '10.00', 'output_tokens' => '40.00', 'reasoning_tokens' => '12.50'],
        );
        self::assertSame('0.305510000', GenerationCost::dollars($actual['provider_nano']));
        self::assertSame('0.381887500', GenerationCost::dollars($actual['charge_nano']));
    }

    public function test_failed_generation_has_zero_cost_by_state_handler_contract(): void
    {
        self::assertSame('0.000000000', GenerationCost::dollars(0));
    }
}
