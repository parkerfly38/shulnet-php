@php
    $goal = (float) $campaign->goal_amount;
    $raised = (float) $summary['committed'];
    $percent = $goal > 0 ? min(100, round($raised / $goal * 100)) : 0;
    $money = fn ($v) => \Illuminate\Support\Number::currency((float) $v, in: $currency, precision: 0);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $campaign->name }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, 'Segoe UI', Arial, sans-serif; color: #111827; background: transparent; }
        .card { border: 1px solid #e5e7eb; border-radius: 12px; padding: 16px; background: #fff; }
        h2 { margin: 0 0 4px; font-size: 18px; }
        .amounts { display: flex; justify-content: space-between; align-items: baseline; margin: 10px 0 6px; }
        .raised { font-size: 24px; font-weight: 700; color: #1e40af; }
        .goal { color: #6b7280; font-size: 14px; }
        .bar { height: 14px; border-radius: 999px; background: #e5e7eb; overflow: hidden; }
        .fill { height: 100%; background: linear-gradient(90deg, #1e40af, #3b82f6); width: {{ $percent }}%; }
        .meta { display: flex; justify-content: space-between; font-size: 13px; color: #4b5563; margin-top: 6px; }
        a.give { display: block; text-align: center; margin-top: 14px; padding: 10px; border-radius: 8px; background: #1e40af; color: #fff; text-decoration: none; font-weight: 600; }
    </style>
</head>
<body>
    <div class="card" role="region" aria-label="{{ $campaign->name }} progress">
        <h2>{{ $campaign->name }}</h2>
        <div class="amounts">
            <span class="raised">{{ $money($raised) }}</span>
            @if ($goal > 0)<span class="goal">of {{ $money($goal) }} goal</span>@endif
        </div>
        @if ($goal > 0)
            <div class="bar" role="progressbar" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100"><div class="fill"></div></div>
        @endif
        <div class="meta">
            <span>{{ $summary['donor_count'] }} {{ \Illuminate\Support\Str::plural('donor', $summary['donor_count']) }}</span>
            @if ($goal > 0)<span>{{ $percent }}%</span>@endif
        </div>
        @if ($campaign->isAcceptingGifts())
            <a class="give" href="{{ $giveUrl }}" target="_top">Give now</a>
        @endif
    </div>
</body>
</html>
