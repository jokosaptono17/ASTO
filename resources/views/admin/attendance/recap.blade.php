<x-layouts.admin title="Rekap absensi" subtitle="Kehadiran P5M, safety talk & kegiatan lain — saringan langsung berlaku tanpa menekan tombol">
@php
    $num = fn ($n) => number_format((int) $n, 0, ',', '.');
    $pct = fn ($part, $whole) => $whole ? (int) round($part / $whole * 100) : null;
    // Perubahan dibanding periode sebelumnya. $goodUp: naik = baik?
    $delta = function ($now, $prev, bool $goodUp = true) {
        if (! $prev && ! $now) return null;
        if (! $prev) return ['text' => 'baru', 'tone' => $goodUp ? 'text-ok' : 'text-alarm-soft', 'icon' => 'ri-arrow-up-line'];
        $d = (int) round(($now - $prev) / $prev * 100);
        if ($d === 0) return ['text' => 'sama', 'tone' => 'text-mist', 'icon' => 'ri-subtract-line'];
        $good = $goodUp ? $d > 0 : $d < 0;

        return ['text' => abs($d).'%', 'tone' => $good ? 'text-ok' : 'text-alarm-soft', 'icon' => $d > 0 ? 'ri-arrow-up-line' : 'ri-arrow-down-line'];
    };
    // Perubahan rasio dalam poin persen (mis. tepat waktu 88% → 90% = naik 2 poin)
    $deltaRate = function (?int $now, ?int $prev) {
        if ($now === null || $prev === null) return null;
        $d = $now - $prev;
        if ($d === 0) return ['text' => 'sama', 'tone' => 'text-mist', 'icon' => 'ri-subtract-line'];

        return ['text' => abs($d).' poin', 'tone' => $d > 0 ? 'text-ok' : 'text-alarm-soft', 'icon' => $d > 0 ? 'ri-arrow-up-line' : 'ri-arrow-down-line'];
    };
    $s = $stats;
    $fatigueTotal = $s['fit'] + $s['coaching'] + $s['risk'];
    $prevFatigue = $previous['fit'] + $previous['coaching'] + $previous['risk'];
    $onTimeNow = $s['total'] ? $pct($s['total'] - $s['late'], $s['total']) : null;
    $onTimePrev = $previous['total'] ? $pct($previous['total'] - $previous['late'], $previous['total']) : null;
    $fitNow = $fatigueTotal ? $pct($s['fit'], $fatigueTotal) : null;
    $fitPrev = $prevFatigue ? $pct($previous['fit'], $prevFatigue) : null;
    $seriesMax = max(1, $series->max('total'));
    $range = $from->isSameDay($to) ? $from->locale('id')->translatedFormat('j F Y')
        : $from->locale('id')->translatedFormat($from->year === $to->year ? 'j M' : 'j M Y').' – '.$to->locale('id')->translatedFormat('j M Y');
    $prevRange = $prevFrom->locale('id')->translatedFormat('j M').' – '.$prevTo->locale('id')->translatedFormat('j M Y');
    $exportBase = route('admin.attendance.recap.export');
    $bucketLabel = ['day' => 'per hari', 'week' => 'per minggu', 'month' => 'per bulan'][$bucket];
@endphp
    <x-slot:actions>
        <a href="{{ $exportBase.(request()->getQueryString() ? '?'.request()->getQueryString() : '') }}" data-live-href="{{ $exportBase }}" class="btn-neon !min-h-11 text-sm"><i class="ri-file-excel-2-line text-lg"></i> Ekspor Excel</a>
    </x-slot:actions>
    @include('admin.attendance._tabs')

    <div x-data="liveFilter({ defaults: @js(['from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString()]) })">
        {{-- ===== Bilah saringan: berlaku langsung ===== --}}
        <form x-ref="form" method="GET" action="{{ route('admin.attendance.recap') }}" class="a-card relative z-20 mb-4 p-3 lg:sticky lg:top-[76px] lg:p-4" role="search" aria-label="Saring rekap absensi">
            <div class="live-bar" x-show="busy" x-cloak aria-hidden="true"></div>

            {{-- Periode --}}
            <div class="flex flex-wrap items-center gap-2">
                <div class="-mx-1 flex max-w-full gap-1 overflow-x-auto px-1" role="group" aria-label="Pilihan cepat periode">
                    @foreach ($presets as $key => $p)
                        <button type="button" @click="set({ from: @js($p['from']), to: @js($p['to']) })"
                                class="shrink-0 rounded-full px-3 py-1.5 text-sm font-semibold whitespace-nowrap transition"
                                :class="values.from === @js($p['from']) && values.to === @js($p['to']) ? 'bg-neon text-on-neon' : 'bg-fg/[0.05] text-fog hover:bg-fg/10 hover:text-ink'">{{ $p['label'] }}</button>
                    @endforeach
                </div>
                <div class="flex w-full items-center gap-2 sm:w-auto lg:ml-auto">
                    <label class="sr-only" for="from">Dari tanggal</label>
                    <input id="from" name="from" type="date" value="{{ $from->toDateString() }}" max="{{ now()->toDateString() }}" class="field min-w-0 flex-1 !rounded-xl !px-3 !py-2 text-sm sm:w-[150px] sm:flex-none">
                    <span class="text-mist">–</span>
                    <label class="sr-only" for="to">Sampai tanggal</label>
                    <input id="to" name="to" type="date" value="{{ $to->toDateString() }}" class="field min-w-0 flex-1 !rounded-xl !px-3 !py-2 text-sm sm:w-[150px] sm:flex-none">
                </div>
            </div>

            {{-- Cari + saringan lain --}}
            <div class="mt-3 flex flex-wrap items-center gap-2">
                <div class="relative min-w-[200px] grow basis-64">
                    <i class="ri-search-line pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-lg text-mist" x-show="!busy"></i>
                    <i class="ri-loader-4-line pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 animate-spin text-lg text-neon" x-show="busy" x-cloak></i>
                    <input type="search" name="q" value="{{ request('q') }}" placeholder="Cari nama atau NRP" autocomplete="off" aria-label="Cari nama atau NRP"
                           class="field !rounded-xl !py-2.5 pl-10 text-sm" @keydown.escape="if ($el.value) { $el.value = ''; read(); run(0) }">
                </div>
                <button type="button" class="btn-ghost !min-h-[42px] !rounded-xl !px-3.5 text-sm lg:hidden" @click="more = !more" :aria-expanded="more">
                    <i class="ri-equalizer-line text-lg"></i> Saringan <span x-show="count" x-cloak class="grid h-5 min-w-5 place-items-center rounded-full bg-neon px-1 text-[11px] font-bold text-on-neon" x-text="count"></span>
                </button>
                <div class="contents" :class="more ? '' : 'max-lg:[&>*]:hidden'">
                    <select name="type" class="field !w-auto min-w-[150px] grow !rounded-xl !py-2.5 text-sm lg:grow-0" aria-label="Kegiatan">
                        <option value="">Semua kegiatan</option>
                        @foreach ($types as $t)<option value="{{ $t->id }}" @selected(request('type') == $t->id)>{{ $t->name }}</option>@endforeach
                    </select>
                    <select name="department" class="field !w-auto min-w-[150px] grow !rounded-xl !py-2.5 text-sm lg:grow-0" aria-label="Seksi">
                        <option value="">Semua seksi</option>
                        @foreach ($departments as $d)<option @selected(request('department') === $d)>{{ $d }}</option>@endforeach
                        <option value="-" @selected(request('department') === '-')>Tanpa seksi</option>
                    </select>
                    @if ($locations->count() > 1)
                        <select name="area" class="field !w-auto min-w-[130px] grow !rounded-xl !py-2.5 text-sm lg:grow-0" aria-label="Area">
                            <option value="">Semua area</option>
                            @foreach ($locations as $l)<option value="{{ $l->id }}" @selected(request('area') == $l->id)>{{ $l->name }}</option>@endforeach
                        </select>
                    @endif
                    <select name="fatigue" class="field !w-auto min-w-[150px] grow !rounded-xl !py-2.5 text-sm lg:grow-0" aria-label="Status fatigue">
                        <option value="">Semua status fatigue</option>
                        @foreach (\App\Models\AttendanceRecord::FATIGUE as $k => $f)<option value="{{ $k }}" @selected(request('fatigue') === $k)>{{ $f['label'] }}</option>@endforeach
                    </select>
                    @foreach ([['late', '1', 'Terlambat', 'ri-time-line'], ['geo', 'unverified', 'Lokasi belum pasti', 'ri-map-pin-line'], ['role', 'pemateri', 'Pemateri', 'ri-mic-line']] as [$name, $val, $label, $icon])
                        <label class="inline-flex h-[42px] cursor-pointer items-center gap-1.5 rounded-xl border border-fg/[0.1] px-3 text-sm font-medium text-fog transition select-none hover:text-ink has-[:checked]:border-neon/60 has-[:checked]:bg-neon/10 has-[:checked]:text-neon">
                            <input type="checkbox" name="{{ $name }}" value="{{ $val }}" @checked(request($name) === $val) class="sr-only"><i class="{{ $icon }}"></i>{{ $label }}
                        </label>
                    @endforeach
                </div>
                <button type="button" x-show="count || values.from !== @js(now()->startOfMonth()->toDateString()) || values.to !== @js(now()->toDateString())" x-cloak @click="reset()" class="inline-flex h-[42px] items-center gap-1 rounded-xl px-2.5 text-sm font-semibold text-mist transition hover:text-ink"><i class="ri-restart-line"></i> Reset</button>
                <noscript><button class="btn-neon !min-h-[42px] text-sm">Terapkan</button></noscript>
            </div>
        </form>

        {{-- ===== Hasil (diganti otomatis saat saringan berubah) ===== --}}
        <div id="rekap-hasil" data-live :class="busy && 'live-busy'" aria-live="polite">
            {{-- Ringkasan saringan --}}
            <div class="mb-4 flex flex-wrap items-center gap-x-3 gap-y-2 text-sm">
                <p class="text-fog"><b class="font-display text-base text-ink">{{ $num($s['total']) }}</b> kehadiran · <b class="text-ink">{{ $range }}</b> <span class="text-mist">({{ $days }} hari, dibanding {{ $prevRange }})</span></p>
                @foreach ($active as $chip)
                    <button type="button" @click="clear(@js($chip['key']))" class="inline-flex items-center gap-1 rounded-full bg-neon/10 py-1 pr-2 pl-3 text-xs font-semibold text-neon ring-1 ring-neon/25 transition hover:bg-neon/20" title="Hapus saringan ini">
                        {{ $chip['label'] }} <i class="ri-close-line text-sm"></i>
                    </button>
                @endforeach
            </div>

            {{-- Angka utama --}}
            @php
                $tiles = [
                    ['Kehadiran', $num($s['total']), 'ri-user-follow-line', $delta($s['total'], $previous['total']), $s['sessions'] ? $num(round($s['total'] / max(1, $s['sessions']))).' rata-rata per sesi' : 'Belum ada sesi'],
                    ['Orang berbeda', $num($s['people']), 'ri-team-line', $delta($s['people'], $previous['people']), $s['speaker'] ? $num($s['speaker']).' kali jadi pemateri' : 'Karyawan unik yang hadir'],
                    ['Sesi', $num($s['sessions']), 'ri-calendar-event-line', $delta($s['sessions'], $previous['sessions']), $days.' hari dalam periode'],
                    ['Tepat waktu', $onTimeNow !== null ? $onTimeNow.'%' : '–', 'ri-time-line', $deltaRate($onTimeNow, $onTimePrev), $s['late'] ? $num($s['late']).' terlambat' : 'Tidak ada yang terlambat'],
                    ['Fit to Work', $fitNow !== null ? $fitNow.'%' : '–', 'ri-heart-pulse-line', $deltaRate($fitNow, $fitPrev), $fatigueTotal ? $num($s['coaching']).' coaching atasan' : 'Belum ada cek fatigue'],
                    ['Fatigue risk', $num($s['risk']), 'ri-alarm-warning-line', $delta($s['risk'], $previous['risk'], false), $s['unverified'] ? $num($s['unverified']).' lokasi belum pasti' : 'Semua lokasi terverifikasi'],
                ];
            @endphp
            <div class="grid grid-cols-2 gap-3 md:grid-cols-3 2xl:grid-cols-6">
                @foreach ($tiles as $i => [$label, $value, $icon, $chg, $sub])
                    <div class="a-card p-4 {{ $i === 5 && $s['risk'] ? 'border-alarm/30' : '' }}">
                        <p class="flex items-center gap-2 text-sm text-mist"><i class="{{ $icon }} text-lg {{ $i === 5 && $s['risk'] ? 'text-alarm' : 'text-neon' }}"></i>{{ $label }}</p>
                        <p class="mt-1 flex items-baseline gap-2">
                            <span class="font-display text-[1.9rem] leading-none font-bold {{ $i === 5 && $s['risk'] ? 'text-alarm' : '' }}">{{ $value }}</span>
                            @if ($chg) <span class="inline-flex items-center text-xs font-semibold {{ $chg['tone'] }}" title="Dibanding {{ $prevRange }}"><i class="{{ $chg['icon'] }}"></i>{{ $chg['text'] }}</span> @endif
                        </p>
                        <p class="mt-2 text-xs text-mist">{{ $sub }}</p>
                    </div>
                @endforeach
            </div>

            <div class="mt-4 grid gap-4 xl:grid-cols-[minmax(0,1.7fr)_minmax(320px,1fr)]">
                {{-- Grafik kehadiran --}}
                <section class="a-card flex flex-col p-4 lg:p-5" x-data="{ tip: null, data: @js($series) }" aria-labelledby="chart-title">
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                        <h2 id="chart-title" class="grow font-display text-lg font-semibold">Kehadiran {{ $bucketLabel }}</h2>
                        <span class="flex items-center gap-1.5 text-xs text-mist"><span class="h-2.5 w-2.5 rounded-sm bg-neon"></span>Tepat waktu</span>
                        <span class="flex items-center gap-1.5 text-xs text-mist"><span class="h-2.5 w-2.5 rounded-sm bg-hivis"></span>Terlambat</span>
                        <span class="flex items-center gap-1.5 text-xs text-mist"><span class="h-2 w-2 rounded-full bg-alarm"></span>Ada fatigue risk</span>
                    </div>
                    @if ($s['total'])
                        <div class="relative mt-5 flex h-52 min-h-52 grow gap-2">
                            {{-- Sumbu Y --}}
                            <div class="flex w-7 shrink-0 flex-col justify-between pb-5 text-right font-display text-[11px] text-mist" aria-hidden="true">
                                <span>{{ $seriesMax }}</span><span>{{ (int) round($seriesMax / 2) }}</span><span>0</span>
                            </div>
                            <div class="relative min-w-0 grow">
                                <div class="pointer-events-none absolute inset-x-0 top-0 bottom-5 flex flex-col justify-between" aria-hidden="true">
                                    <span class="border-t border-dashed border-fg/[0.08]"></span><span class="border-t border-dashed border-fg/[0.08]"></span><span class="border-t border-fg/[0.12]"></span>
                                </div>
                                <div class="relative flex h-full items-end gap-[3px]" role="img" aria-label="Grafik kehadiran {{ $bucketLabel }}, {{ $range }}" @mouseleave="tip = null">
                                    @foreach ($series as $i => $b)
                                        @php $onTime = $b['total'] - $b['late']; @endphp
                                        <div class="group relative flex h-full min-w-0 flex-1 cursor-default flex-col justify-end pb-5 {{ $b['weekend'] ? 'bg-fg/[0.025]' : '' }}" @mouseenter="tip = {{ $i }}" @focus="tip = {{ $i }}" tabindex="-1">
                                            @if ($b['risk'])<span class="mx-auto mb-1 h-1.5 w-1.5 shrink-0 rounded-full bg-alarm"></span>@endif
                                            <div class="w-full rounded-t-[3px] transition {{ $b['today'] ? 'bg-neon' : 'bg-neon/75 group-hover:bg-neon' }}" style="height: {{ $onTime ? max(2, $onTime / $seriesMax * 100) : 0 }}%"></div>
                                            <div class="w-full bg-hivis/90" style="height: {{ $b['late'] / $seriesMax * 100 }}%"></div>
                                            <span class="absolute inset-x-0 bottom-0 truncate text-center text-[10px] leading-4 {{ $b['today'] ? 'font-semibold text-neon' : 'text-mist' }} {{ count($series) > 16 && ! $b['month_start'] && $i % 2 ? 'max-sm:invisible' : '' }}">{{ $b['label'] }}</span>
                                        </div>
                                    @endforeach
                                </div>
                                {{-- Tooltip --}}
                                <template x-if="tip !== null && data[tip]">
                                    <div class="pointer-events-none absolute -top-2 z-10 w-48 -translate-x-1/2 -translate-y-full rounded-xl border border-fg/10 bg-ridge p-3 text-xs shadow-pop"
                                         :style="`left: clamp(96px, ${(tip + 0.5) / data.length * 100}%, calc(100% - 96px))`">
                                        <p class="font-semibold text-ink" x-text="data[tip].full"></p>
                                        <p class="mt-1.5 flex justify-between text-fog"><span>Hadir</span><b class="font-display text-ink" x-text="data[tip].total"></b></p>
                                        <p class="flex justify-between text-fog"><span>Terlambat</span><b class="font-display text-hivis" x-text="data[tip].late"></b></p>
                                        <p class="flex justify-between text-fog"><span>Fatigue risk</span><b class="font-display" :class="data[tip].risk ? 'text-alarm' : 'text-mist'" x-text="data[tip].risk"></b></p>
                                    </div>
                                </template>
                            </div>
                        </div>
                    @else
                        <div class="mt-5 grid min-h-52 grow place-items-center rounded-xl border border-dashed border-fg/10 text-center">
                            <p class="text-sm text-mist"><i class="ri-bar-chart-2-line block text-3xl text-mist/60"></i>Tidak ada kehadiran pada periode & saringan ini.<br><button type="button" @click="reset()" class="mt-1 font-semibold text-neon">Reset saringan</button></p>
                        </div>
                    @endif
                </section>

                {{-- Fatigue + per kegiatan --}}
                <section class="a-card p-4 lg:p-5" aria-labelledby="fatigue-title">
                    <h2 id="fatigue-title" class="font-display text-lg font-semibold">Status fatigue</h2>
                    @if ($fatigueTotal)
                        <div class="mt-4 flex h-3 overflow-hidden rounded-full bg-fg/[0.06]" role="img" aria-label="Fit {{ $pct($s['fit'], $fatigueTotal) }}%, coaching {{ $pct($s['coaching'], $fatigueTotal) }}%, risk {{ $pct($s['risk'], $fatigueTotal) }}%">
                            <div class="bg-ok" style="width: {{ $s['fit'] / $fatigueTotal * 100 }}%"></div>
                            <div class="bg-hivis" style="width: {{ $s['coaching'] / $fatigueTotal * 100 }}%"></div>
                            <div class="bg-alarm" style="width: {{ $s['risk'] / $fatigueTotal * 100 }}%"></div>
                        </div>
                        <ul class="mt-3 space-y-1 text-sm">
                            @foreach (['fit' => 'bg-ok', 'coaching' => 'bg-hivis', 'risk' => 'bg-alarm'] as $k => $bg)
                                <li>
                                    <button type="button" @click="set({ fatigue: @js(request('fatigue') === $k ? '' : $k) })" class="flex w-full items-center gap-2 rounded-lg px-1.5 py-1 text-left transition hover:bg-fg/[0.05] {{ request('fatigue') === $k ? 'bg-fg/[0.06]' : '' }}" title="Saring {{ \App\Models\AttendanceRecord::FATIGUE[$k]['label'] }}">
                                        <span class="h-2.5 w-2.5 rounded-sm {{ $bg }}"></span><span class="grow">{{ \App\Models\AttendanceRecord::FATIGUE[$k]['label'] }}</span>
                                        <span class="font-display font-semibold">{{ $num($s[$k]) }}</span><span class="w-10 text-right text-mist">{{ $pct($s[$k], $fatigueTotal) }}%</span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="mt-3 text-sm text-mist">Belum ada data cek tidur pada periode ini.</p>
                    @endif

                    @if ($byType->isNotEmpty())
                        <h3 class="mt-5 border-t border-fg/[0.06] pt-4 text-sm font-semibold text-fog">Per kegiatan</h3>
                        <ul class="mt-2 space-y-2.5">
                            @foreach ($byType as $row)
                                @php $t = $row['type']; @endphp
                                <li>
                                    <button type="button" @click="set({ type: @js(request('type') == $t->id ? '' : (string) $t->id) })" class="w-full text-left" title="Saring {{ $t->name }}">
                                        <span class="flex items-center gap-2 text-sm">
                                            <i class="tint {{ $t->icon }}" style="--tint: {{ $t->color }}"></i>
                                            <span class="grow font-medium">{{ $t->name }}</span>
                                            <span class="text-xs text-mist">{{ $row['sessions'] }} sesi</span>
                                            <span class="w-10 text-right font-display font-semibold">{{ $num($row['total']) }}</span>
                                        </span>
                                        <span class="mt-1 block h-1.5 overflow-hidden rounded-full bg-fg/[0.06]"><span class="tint block h-full rounded-full" style="--tint: {{ $t->color }}; background: var(--tint-ink); width: {{ $row['total'] / max(1, $s['total']) * 100 }}%"></span></span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            </div>

            <div class="mt-4 grid gap-4 xl:grid-cols-[minmax(0,1.7fr)_minmax(320px,1fr)]">
                {{-- Per seksi --}}
                <section class="a-card overflow-x-auto" aria-labelledby="sect-title">
                    <h2 id="sect-title" class="px-4 pt-4 font-display text-lg font-semibold lg:px-5">Per seksi</h2>
                    <table class="mt-2 w-full min-w-[560px]">
                        <thead><tr><th class="a-th lg:pl-5">Seksi</th><th class="a-th">Porsi kehadiran</th><th class="a-th text-right">Orang</th><th class="a-th text-right">Terlambat</th><th class="a-th text-right">Coaching</th><th class="a-th text-right lg:pr-5">Risk</th></tr></thead>
                        <tbody>
                            @forelse ($sections as $row)
                                <tr class="transition hover:bg-fg/[0.02]">
                                    <td class="a-td font-medium lg:pl-5">
                                        <button type="button" @click="set({ department: @js(request('department') === ($row['name'] === 'Tanpa seksi' ? '-' : $row['name']) ? '' : ($row['name'] === 'Tanpa seksi' ? '-' : $row['name'])) })" class="text-left hover:text-neon" title="Saring seksi ini">{{ $row['name'] }}</button>
                                    </td>
                                    <td class="a-td">
                                        <span class="flex items-center gap-2"><span class="w-9 text-right font-display font-semibold">{{ $num($row['total']) }}</span>
                                            <span class="h-1.5 w-28 overflow-hidden rounded-full bg-fg/[0.06]"><span class="block h-full rounded-full bg-neon/70" style="width: {{ $row['total'] / max(1, $sections->max('total')) * 100 }}%"></span></span></span>
                                    </td>
                                    <td class="a-td text-right font-display">{{ $row['people'] }}</td>
                                    <td class="a-td text-right font-display {{ $row['late'] ? 'text-hivis' : 'text-mist' }}">{{ $row['late'] }} <span class="text-xs text-mist">{{ $row['late'] ? '('.$pct($row['late'], $row['total']).'%)' : '' }}</span></td>
                                    <td class="a-td text-right font-display {{ $row['coaching'] ? 'text-hivis' : 'text-mist' }}">{{ $row['coaching'] }}</td>
                                    <td class="a-td text-right font-display lg:pr-5 {{ $row['risk'] ? 'font-bold text-alarm' : 'text-mist' }}">{{ $row['risk'] }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="a-td py-8 text-center text-mist">Belum ada data pada periode ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </section>

                {{-- Perlu perhatian + pemateri --}}
                <section class="a-card p-4 lg:p-5" aria-labelledby="watch-title">
                    <h2 id="watch-title" class="font-display text-lg font-semibold">Perlu perhatian</h2>
                    <p class="text-xs text-mist">Fatigue risk ≥ 2× atau terlambat ≥ 3× pada periode ini</p>
                    @forelse ($watch as $w)
                        <button type="button" @click="set({ q: @js($w->nrp) })" class="mt-2 flex w-full items-center gap-3 rounded-xl px-2 py-2 text-left transition hover:bg-fg/[0.05]" title="Lihat kehadiran {{ \Illuminate\Support\Str::title(\Illuminate\Support\Str::lower($w->name)) }}">
                            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full {{ $w->risk >= 2 ? 'bg-alarm/15 text-alarm' : 'bg-hivis/15 text-hivis' }}"><i class="{{ $w->risk >= 2 ? 'ri-alarm-warning-line' : 'ri-time-line' }}"></i></span>
                            <span class="min-w-0 grow leading-tight">
                                <span class="block truncate text-sm font-semibold">{{ \Illuminate\Support\Str::title(\Illuminate\Support\Str::lower($w->name)) }}</span>
                                <span class="block truncate text-xs text-mist">{{ $w->nrp }} · {{ $w->department ?: 'Tanpa seksi' }}</span>
                            </span>
                            <span class="shrink-0 text-right text-xs leading-tight">
                                @if ($w->risk) <span class="block font-semibold text-alarm">{{ $w->risk }}× risk</span> @endif
                                @if ($w->late) <span class="block text-hivis">{{ $w->late }}× telat</span> @endif
                            </span>
                        </button>
                    @empty
                        <p class="mt-3 flex items-center gap-2 text-sm text-mist"><i class="ri-checkbox-circle-line text-lg text-ok"></i> Tidak ada pola yang perlu ditindaklanjuti.</p>
                    @endforelse

                    @if ($speakers->isNotEmpty())
                        <h3 class="mt-5 border-t border-fg/[0.06] pt-4 text-sm font-semibold text-fog">Pemateri teraktif</h3>
                        <ul class="mt-2 space-y-1.5 text-sm">
                            @foreach ($speakers as $sp)
                                <li class="flex items-center gap-2"><i class="ri-mic-line text-neon"></i><span class="grow truncate">{{ \Illuminate\Support\Str::title(\Illuminate\Support\Str::lower($sp->name)) }}</span><span class="font-display text-mist">{{ $sp->total }}×</span></li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            </div>

            {{-- Detail --}}
            <section id="rekap-detail" class="a-card mt-4 scroll-mt-40 overflow-x-auto" aria-labelledby="detail-title">
                <div class="flex flex-wrap items-center gap-2 px-4 pt-4 lg:px-5">
                    <h2 id="detail-title" class="grow font-display text-lg font-semibold">Detail kehadiran</h2>
                    <span class="text-sm text-mist">{{ $num($records->total()) }} baris · terbaru dulu</span>
                </div>
                <table class="mt-2 w-full min-w-[820px]">
                    <thead><tr><th class="a-th lg:pl-5">Waktu</th><th class="a-th">Kegiatan</th><th class="a-th">Karyawan</th><th class="a-th">Seksi & lokasi</th><th class="a-th">Tidur</th><th class="a-th lg:pr-5">Status</th></tr></thead>
                    <tbody>
                        @forelse ($records as $r)
                            @php $f = $r->fatigue ? \App\Models\AttendanceRecord::FATIGUE[$r->fatigue] : null; @endphp
                            <tr class="transition hover:bg-fg/[0.02]">
                                <td class="a-td whitespace-nowrap lg:pl-5"><span class="font-display">{{ $r->checked_in_at->format('d/m H:i') }}</span>@if ($r->is_late) <span class="chip-penting ml-1 !py-0">Telat</span>@endif</td>
                                <td class="a-td"><a href="{{ route('admin.attendance.show', $r->session) }}" class="hover:text-neon"><span class="tint" style="--tint: {{ $r->session->type->color }}">●</span> {{ $r->session->type->name }}</a><div class="max-w-[220px] truncate text-xs text-mist">{{ $r->session->title }}</div></td>
                                <td class="a-td">{{ \Illuminate\Support\Str::title(\Illuminate\Support\Str::lower($r->name)) }}{{ $r->role === 'pemateri' ? ' ⭐' : '' }}<div class="font-display text-xs text-mist">{{ $r->nrp }}</div></td>
                                <td class="a-td text-fog">{{ $r->department ?: '–' }}<div class="text-xs {{ $r->geo_status === 'unverified' ? 'text-hivis' : 'text-mist' }}">{{ $r->geo_status === 'none' ? '' : $r->geoLabel() }}</div></td>
                                <td class="a-td font-display text-fog">{{ $r->sleepLabel() ?? '–' }}</td>
                                <td class="a-td lg:pr-5">@if ($f)<span class="chip {{ ['ok' => 'bg-ok/15 text-ok', 'neon' => 'bg-neon/15 text-neon', 'hivis' => 'bg-hivis/15 text-hivis', 'alarm' => 'bg-alarm/15 text-alarm-soft'][$f['tone']] }}"><i class="{{ $f['icon'] }}"></i>{{ $f['label'] }}</span>@else<span class="text-mist">–</span>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="a-td py-10 text-center text-mist">Tidak ada kehadiran yang cocok dengan saringan. <button type="button" @click="reset()" class="font-semibold text-neon">Reset saringan</button></td></tr>
                        @endforelse
                    </tbody>
                </table>
                @if ($records->hasPages()) <div class="border-t border-fg/[0.06] px-4 py-3 lg:px-5">{{ $records->links('admin.pagination') }}</div> @endif
            </section>
        </div>
    </div>
</x-layouts.admin>
