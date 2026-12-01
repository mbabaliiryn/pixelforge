<?php

namespace App\Services;

final class GenerationCost
{
    private const DEFAULT_RATES = [
        'input_text_tokens' => '5.00', 'input_image_tokens' => '10.00',
        'output_tokens' => '40.00', 'reasoning_tokens' => '12.50',
    ];

    public static function estimate(string $prompt, int $referenceCount, string $quality, string $size, array $pricing = []): array
    {
        $tokens = $pricing['tokens'] ?? [];
        $rates = $pricing['rates'] ?? self::DEFAULT_RATES;
        $output = (int) ($tokens['output'][$quality][$size] ?? self::defaultOutput($quality, $size));
        $reasoningMax = (int) ($tokens['reasoning'][$quality]['max'] ?? ['low' => 500, 'medium' => 2000, 'high' => 8000][$quality]);
        $charactersPerToken = max(1, (int) ($tokens['characters_per_text_token'] ?? 4));
        $variance = (string) ($tokens['text_token_variance'] ?? '0.15');
        [$varianceWhole, $varianceFraction] = array_pad(explode('.', $variance, 2), 2, '');
        $varianceBasisPoints = ((int) $varianceWhole * 10000) + (int) str_pad(substr($varianceFraction, 0, 4), 4, '0');
        $textEstimate = (int) ceil(mb_strlen($prompt, 'UTF-8') / $charactersPerToken);
        $textMax = intdiv(($textEstimate * (10000 + $varianceBasisPoints)) + 9999, 10000);
        $referenceTokens = (int) ($tokens['per_reference_image'] ?? 765);
        $nano = ($textMax * self::nanoPerToken($rates['input_text_tokens'] ?? '5.00'))
            + ($referenceCount * $referenceTokens * self::nanoPerToken($rates['input_image_tokens'] ?? '10.00'))
            + ($output * self::nanoPerToken($rates['output_tokens'] ?? '40.00'))
            + ($reasoningMax * self::nanoPerToken($rates['reasoning_tokens'] ?? '12.50'));

        return ['provider_nano' => $nano, 'charge_nano' => self::markup($nano)];
    }

    public static function actual(array $usage, array $rates): array
    {
        $fields = ['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'];
        $nano = 0;
        foreach ($fields as $field) {
            $perTokenNano = self::nanoPerToken((string) ($rates[$field] ?? self::DEFAULT_RATES[$field]));
            $tokens = max(0, (int) ($usage[$field] ?? 0));
            $nano += $tokens * $perTokenNano;
        }
        return ['provider_nano' => $nano, 'charge_nano' => self::markup($nano)];
    }

    public static function nano(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        return ((int) $whole * 1_000_000_000) + (int) str_pad(substr($fraction, 0, 9), 9, '0');
    }

    public static function dollars(int $nano): string
    {
        return sprintf('%d.%09d', intdiv($nano, 1_000_000_000), $nano % 1_000_000_000);
    }

    private static function nanoPerToken(string $rate): int
    {
        [$whole, $fraction] = array_pad(explode('.', $rate, 2), 2, '');
        $rateThousandths = ((int) $whole * 1000) + (int) str_pad(substr($fraction, 0, 3), 3, '0');
        return $rateThousandths;
    }

    private static function markup(int $nano): int
    {
        return intdiv(($nano * 125) + 50, 100);
    }

    private static function defaultOutput(string $quality, string $size): int
    {
        $landscape = $size !== '1024x1024';
        return match ($quality) {
            'low' => $landscape ? 420 : 280,
            'high' => $landscape ? 6450 : 4300,
            default => $landscape ? 1650 : 1100,
        };
    }
}
