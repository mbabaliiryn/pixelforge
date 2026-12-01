<?php

namespace App\Http\Controllers;

use App\Models\Generation;
use App\Services\GenerationCost;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Inertia;
use Inertia\Response;

class AdminReportController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $start = $request->string('start_date')->toString() ?: now('UTC')->subDays(29)->toDateString();
        $end = $request->string('end_date')->toString() ?: now('UTC')->toDateString();
        validator(['start_date' => $start, 'end_date' => $end], [
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ])->validate();
        $startDay = \Illuminate\Support\Carbon::parse($start, 'UTC');
        $endDay = \Illuminate\Support\Carbon::parse($end, 'UTC');
        abort_if($startDay->diffInDays($endDay) > 91, 422, 'Report range cannot exceed 92 days.');

        $usage = Http::baseUrl(rtrim(config('services.pixelforge.base_url'), '/'))->acceptJson()
            ->withToken(config('services.pixelforge.api_key'))->timeout(12)
            ->get('/usage', ['start_date' => $start, 'end_date' => $end])->throw()->json();

        $groups = Generation::query()->with('user:id,name,email')
            ->where('status', 'succeeded')
            ->whereBetween('completed_at', [$startDay->startOfDay(), $endDay->endOfDay()])
            ->get()->groupBy(fn (Generation $generation) => $generation->completed_at->utc()->toDateString());

        $byUserDay = $groups->map(function ($dayGenerations) {
            return $dayGenerations->groupBy('user_id')->map(function ($items) {
                $charged = 0;
                $provider = 0;
                foreach ($items as $item) {
                    $charged += GenerationCost::nano((string) $item->charged_usd);
                    $provider += GenerationCost::nano((string) $item->provider_cost_usd);
                }
                return [
                    'user' => $items->first()->user->only(['name', 'email']),
                    'generations' => $items->count(),
                    'charged_usd' => GenerationCost::dollars($charged),
                    'provider_cost_usd' => GenerationCost::dollars($provider),
                    'profit_usd' => GenerationCost::dollars($charged - $provider),
                ];
            })->values();
        });

        return Inertia::render('AdminReport', [
            'startDate' => $start, 'endDate' => $end, 'providerUsage' => $usage, 'byUserDay' => $byUserDay,
        ]);
    }
}
