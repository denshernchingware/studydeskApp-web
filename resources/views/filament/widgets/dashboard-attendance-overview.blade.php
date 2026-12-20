<x-filament-widgets::widget>
    <style>
        .sd-att-overview { --sd-border: #dedfec; --sd-panel: #fafafe; --sd-track: #e6e7f1; --sd-ink: #171a2a; --sd-muted: #505873; --sd-purple: #654bd2; --sd-present: #15805b; --sd-absent: #bd3851; --sd-unmarked: #61708b; }
        .dark .sd-att-overview { --sd-border: #34384b; --sd-panel: #191c29; --sd-track: #393e52; --sd-ink: #f1f3fa; --sd-muted: #b6bdd1; --sd-purple: #ac9dff; --sd-present: #4dd6a2; --sd-absent: #fc7a8d; --sd-unmarked: #9ba6ba; }
        .sd-att-overview, .sd-att-card { min-width: 0; color: var(--sd-ink); }
        .sd-att-head, .sd-att-legend { display: flex; align-items: center; flex-wrap: wrap; gap: .5rem 1rem; }
        .sd-att-head { justify-content: space-between; }
        .sd-att-sub { color: var(--sd-muted); font-size: .875rem; }
        .sd-att-kpis, .sd-att-graphs { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: .875rem; margin-top: 1rem; }
        .sd-att-graphs { grid-template-columns: minmax(0,1fr); }
        .sd-att-card { background: var(--sd-panel); border: 1px solid var(--sd-border); border-radius: 1rem; padding: clamp(.75rem, 2vw, 1.1rem); }
        .sd-att-count { display: block; font-size: clamp(1.45rem,2.6vw,2rem); color: var(--sd-series,var(--sd-purple)); font-weight: 700; }
        .sd-att-present { --sd-series: var(--sd-present); } .sd-att-absent { --sd-series: var(--sd-absent); } .sd-att-unmarked { --sd-series: var(--sd-unmarked); }
        .sd-att-scale { display: grid; grid-template-columns: 2.5rem minmax(0,1fr); gap: .45rem; margin-top: 1rem; align-items: start; }
        .sd-att-axis { display: flex; flex-direction: column; justify-content: space-between; height: 8.5rem; color: var(--sd-muted); font-size: .72rem; text-align: right; }
        .sd-att-plot { min-width: 0; height: 8.5rem; border-top: 1px solid var(--sd-track); border-bottom: 1px solid var(--sd-track); }
        .sd-att-columns, .sd-att-labels { display: grid; grid-template-columns: repeat(var(--sd-columns),minmax(0,1fr)); }
        .sd-att-column { height: 100%; display: flex; align-items: flex-end; justify-content: center; min-width: 0; }
        .sd-att-stack { width: 70%; max-width: 2rem; overflow: hidden; border-radius: .2rem .2rem 0 0; display: flex; flex-direction: column-reverse; }
        .sd-att-segment { background: var(--sd-series); }
        .sd-att-labels { padding-top: .45rem; text-align: center; color: var(--sd-muted); font-size: .72rem; }
        .sd-att-month-label[aria-hidden="true"] { visibility: hidden; }
        .sd-att-trend { position: relative; }
        .sd-att-trend svg { display: block; width: 100%; height: 100%; overflow: visible; color: var(--sd-purple); }
        .sd-att-target { stroke: #ae732c; stroke-dasharray: 4 4; }
        .dark .sd-att-target { stroke: #e4bd87; }
        .sd-att-legend { margin-top: .8rem; font-size: .75rem; }
        .sd-att-legend i { width: .55rem; height: .55rem; border-radius: 50%; display: inline-block; background: var(--sd-series); margin-inline-end: .25rem; }
        .sd-att-details { margin-top: .75rem; font-size: .75rem; color: var(--sd-muted); }
        .sd-att-details summary { cursor: pointer; }
        .sd-att-details ul { display: grid; gap: .25rem; margin: .5rem 0 0; }
        @media (min-width: 760px) { .sd-att-kpis { grid-template-columns: repeat(4,minmax(0,1fr)); } }
        @media (min-width: 1200px) { .sd-att-graphs { grid-template-columns: minmax(0,1.65fr) minmax(0,1fr); } }
    </style>
    <x-filament::section heading="Attendance overview">
        <div class="sd-att-overview" wire:poll.15s.visible>
            <div class="sd-att-head">
                <p class="sd-att-sub">{{ $overview['dateRange'] ?? 'Select a semester to see attendance.' }}</p>
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="filter" aria-label="Attendance chart period">
                        <option value="weekly">Weekly</option>
                        <option value="monthly">Monthly</option>
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>

            @if ($overview !== null)
                @php
                    $totals = $overview['totals'];
                    $daily = $overview['daily'];
                    $trend = $overview['trend'];
                    $max = max(1, ...array_column($daily, 'expected'));
                    $isMonthly = $filter === 'monthly';
                    $segments = ['present' => 'Present', 'absent' => 'Absent', 'unmarked' => 'Unmarked'];
                    $points = collect($trend)->map(fn ($week, $index) => [
                        'x' => round(($index + .5) * 1000 / count($trend), 2),
                        'y' => $week['rate'] === null ? null : 100 - $week['rate'],
                    ])->all();
                @endphp
                <div class="sd-att-kpis">
                    <div class="sd-att-card">
                        <span class="sd-att-sub">Attendance {{ $periodLabel }}</span>
                        <strong class="sd-att-count">{{ $totals['rate'] === null ? '—' : number_format($totals['rate'], 1).'%' }}</strong>
                        <span class="sd-att-sub">{{ $totals['present'] }} of {{ $totals['expected'] }} expected classes</span>
                    </div>
                    @foreach ($segments as $status => $label)
                        <div class="sd-att-card sd-att-{{ $status }}">
                            <span class="sd-att-sub">{{ $label }}</span>
                            <strong class="sd-att-count">{{ $totals[$status] }}</strong>
                        </div>
                    @endforeach
                </div>

                <div class="sd-att-graphs" data-attendance-layout>
                    <section class="sd-att-card" aria-labelledby="sd-att-daily-heading">
                        <h3 class="font-semibold" id="sd-att-daily-heading">Daily attendance</h3>
                        <p class="sd-att-sub">One bar per day, grouped by attendance status.</p>
                        <div class="sd-att-scale" style="--sd-columns: {{ count($daily) }}" aria-hidden="true">
                            <div class="sd-att-axis"><span>{{ $max }}</span><span>0</span></div>
                            <div>
                                <div class="sd-att-plot sd-att-columns">
                                    @foreach ($daily as $day)
                                        <div class="sd-att-column" title="{{ $day['label'] }}: {{ $day['present'] }} present, {{ $day['absent'] }} absent, {{ $day['unmarked'] }} unmarked">
                                            @if ($day['expected'] > 0)
                                                <div class="sd-att-stack" style="height: {{ 100 * $day['expected'] / $max }}%">
                                                    @foreach ($segments as $status => $label)
                                                        @if ($day[$status] > 0)
                                                            <div class="sd-att-segment sd-att-{{ $status }}" style="flex: {{ $day[$status] }}"></div>
                                                        @endif
                                                    @endforeach
                                                </div>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                                <div class="sd-att-labels">
                                    @foreach ($daily as $day)
                                        <span class="sd-att-month-label" @if ($isMonthly && ! $loop->first && ($loop->index % 5 !== 0)) aria-hidden="true" @endif>{{ $day['short'] }}</span>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                        <div class="sd-att-legend">
                            @foreach ($segments as $status => $label)
                                <span class="sd-att-{{ $status }}"><i aria-hidden="true"></i>{{ $label }}</span>
                            @endforeach
                        </div>
                        <details class="sd-att-details">
                            <summary>Daily breakdown</summary>
                            <ul>
                                @foreach ($daily as $day)
                                    <li>{{ $day['label'] }}: {{ $day['present'] }} present, {{ $day['absent'] }} absent, {{ $day['unmarked'] }} unmarked</li>
                                @endforeach
                            </ul>
                        </details>
                    </section>

                    <section class="sd-att-card" aria-labelledby="sd-att-trend-heading">
                        <h3 class="font-semibold" id="sd-att-trend-heading">Attendance trend</h3>
                        <p class="sd-att-sub">{{ $isMonthly ? 'Weekly rates within the selected month.' : 'Weekly rates for the last four weeks.' }}</p>
                        <div class="sd-att-scale" style="--sd-columns: {{ count($trend) }}" aria-hidden="true">
                            <div class="sd-att-axis"><span>100%</span><span>50%</span><span>0%</span></div>
                            <div>
                                <div class="sd-att-plot sd-att-trend">
                                    <svg viewBox="0 0 1000 100" preserveAspectRatio="none" aria-hidden="true">
                                        <line x1="0" y1="50" x2="1000" y2="50" stroke="var(--sd-track)" vector-effect="non-scaling-stroke" />
                                        <line x1="0" y1="25" x2="1000" y2="25" class="sd-att-target" vector-effect="non-scaling-stroke" />
                                        @foreach ($points as $index => $point)
                                            @if ($point['y'] !== null)
                                                @php($previous = $points[$index - 1] ?? null)
                                                @if (($previous['y'] ?? null) !== null)
                                                    <line x1="{{ $previous['x'] }}" y1="{{ $previous['y'] }}" x2="{{ $point['x'] }}" y2="{{ $point['y'] }}" stroke="currentColor" stroke-width="2.5" vector-effect="non-scaling-stroke" />
                                                @endif
                                                <line x1="{{ $point['x'] }}" y1="{{ $point['y'] }}" x2="{{ $point['x'] }}" y2="{{ $point['y'] }}" stroke="currentColor" stroke-width="6" stroke-linecap="round" vector-effect="non-scaling-stroke">
                                                    <title>{{ $trend[$index]['label'] }}: {{ number_format($trend[$index]['rate'], 1) }}%</title>
                                                </line>
                                            @endif
                                        @endforeach
                                    </svg>
                                </div>
                                <div class="sd-att-labels">
                                    @foreach ($trend as $week)
                                        <span>{{ $week['label'] }}</span>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                        <div class="sd-att-legend">
                            <span>75% reference target</span>
                            @if (($trend[array_key_last($trend)]['rate'] ?? null) !== null)
                                <strong>Latest week: {{ number_format($trend[array_key_last($trend)]['rate'], 1) }}%</strong>
                            @endif
                        </div>
                        <details class="sd-att-details">
                            <summary>Weekly breakdown</summary>
                            <ul>
                                @foreach ($trend as $week)
                                    <li>From {{ $week['label'] }}: {{ $week['rate'] === null ? 'No expected classes' : number_format($week['rate'], 1).'% ('.$week['present'].' of '.$week['expected'].')' }}</li>
                                @endforeach
                            </ul>
                        </details>
                    </section>
                </div>
            @endif
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
