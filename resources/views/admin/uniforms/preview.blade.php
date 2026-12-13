<x-layouts.admin title="Pratinjau impor ukuran" :subtitle="$file">
@php
    $num = fn ($n) => number_format((int) $n, 0, ',', '.');
    $nChange = count($plan['change']);
    $diff = fn ($old, $new) => $old === $new
        ? '<span class="size-chip">'.e($new ?? '–').'</span>'
        : ($old === null ? '<span class="text-xs text-mist">kosong</span>' : '<span class="text-sm text-mist line-through decoration-fg/30">'.e($old).'</span>')
            .' <i class="ri-arrow-right-line text-mist"></i> <span class="size-chip !border-neon/50 !text-neon">'.e($new ?? '–').'</span>';
    $groups = [
        'protected' => ['Diisi sendiri oleh karyawan', 'ri-user-smile-line', 'text-info', 'Ukuran di AstoOne berbeda dengan file, tetapi diisi sendiri oleh karyawan sehingga tidak ditimpa.'],
        'invalid' => ['Ukuran di file tidak terbaca', 'ri-error-warning-line', 'text-alarm-soft', 'Isi kolom ukuran kosong atau tidak dikenal (mis. 0, #N/A). Data di AstoOne tidak diubah.'],
        'missing' => ['NRP tidak terdaftar di AstoOne', 'ri-user-unfollow-line', 'text-hivis', 'Tambahkan lewat menu Pengguna bila perlu, lalu impor lagi.'],
        'same' => ['Sudah sama', 'ri-check-double-line', 'text-mist', 'Tidak ada yang berubah.'],
    ];
@endphp
    <x-slot:actions>
        <form method="POST" action="{{ route('admin.uniforms.cancel') }}">
            @csrf <button class="btn-ghost !min-h-11 text-sm"><i class="ri-close-line text-lg"></i> Batal</button>
        </form>
    </x-slot:actions>

    <div class="max-w-5xl space-y-5">
        {{-- Ringkasan & keputusan --}}
        <section class="a-card relative overflow-hidden p-5 lg:p-6">
            <x-contour class="pointer-events-none absolute -top-16 -right-24 h-64 w-[460px] opacity-20" />
            <div class="relative flex flex-wrap items-start gap-x-8 gap-y-5">
                <div class="min-w-0 grow">
                    <p class="text-sm text-mist">{{ $num($plan['total']) }} baris NRP terbaca dari file</p>
                    <p class="mt-1 font-display text-4xl font-bold {{ $nChange ? 'text-neon' : '' }}">{{ $num($nChange) }} <span class="font-sans text-lg font-semibold text-ink">{{ $nChange ? 'karyawan akan diperbarui' : 'perubahan' }}</span></p>
                    <div class="mt-3 flex flex-wrap gap-2 text-xs">
                        <span class="chip-berakhir">{{ $num(count($plan['same'])) }} sudah sama</span>
                        @if (count($plan['protected'])) <span class="chip-info">{{ $num(count($plan['protected'])) }} diisi sendiri</span> @endif
                        @if (count($plan['invalid'])) <span class="chip-nonaktif">{{ $num(count($plan['invalid'])) }} tidak terbaca</span> @endif
                        @if (count($plan['missing'])) <span class="chip-penting">{{ $num(count($plan['missing'])) }} NRP tidak terdaftar</span> @endif
                    </div>
                    <ul class="mt-4 space-y-1 text-xs text-mist">
                        @if ($plan['partial']) <li><i class="ri-information-line text-info"></i> {{ $plan['partial'] }} baris hanya punya satu ukuran yang sah — ukuran lainnya tetap seperti di AstoOne.</li> @endif
                        @if ($plan['duplicates']) <li><i class="ri-file-copy-line"></i> {{ $plan['duplicates'] }} NRP muncul lebih dari sekali — yang dipakai baris terakhir.</li> @endif
                        @if ($plan['not_in_file']) <li><i class="ri-user-search-line"></i> {{ $num($plan['not_in_file']) }} karyawan aktif di AstoOne tidak ada di file (tidak diubah).</li> @endif
                    </ul>
                </div>
                <form method="POST" action="{{ route('admin.uniforms.apply') }}" class="w-full space-y-3 sm:w-auto sm:min-w-[280px]">
                    @csrf
                    <input type="hidden" name="overwrite_self" value="{{ $keepSelf ? 0 : 1 }}">
                    @if (count($plan['protected']) || ! $keepSelf)
                        <a href="{{ $keepSelf ? route('admin.uniforms.preview', ['timpa' => 1]) : route('admin.uniforms.preview') }}" class="flex items-center gap-3 rounded-xl bg-fg/[0.04] p-3 text-sm" role="switch" aria-checked="{{ $keepSelf ? 'true' : 'false' }}">
                            <span class="relative h-6 w-11 shrink-0 rounded-full transition {{ $keepSelf ? 'bg-neon' : 'bg-fg/20' }}"><span class="absolute top-0.5 left-0.5 h-5 w-5 rounded-full bg-white shadow transition {{ $keepSelf ? 'translate-x-5' : '' }}"></span></span>
                            <span class="leading-tight"><span class="block font-semibold">Lindungi isian karyawan</span><span class="text-xs text-mist">{{ $keepSelf ? 'Ukuran yang diisi sendiri tidak ditimpa' : 'Ukuran yang diisi sendiri ikut ditimpa file' }}</span></span>
                        </a>
                    @endif
                    <button class="btn-neon w-full !min-h-12" @disabled(! $nChange)><i class="ri-check-line text-lg"></i> {{ $nChange ? 'Simpan '.$num($nChange).' perubahan' : 'Tidak ada perubahan' }}</button>
                    <p class="text-center text-xs text-mist">Tercatat di log aktivitas atas nama Anda.</p>
                </form>
            </div>
        </section>

        {{-- Akan diperbarui --}}
        @if ($nChange)
            <section class="a-card overflow-hidden" aria-labelledby="g-change">
                <h2 id="g-change" class="flex items-center gap-2 px-5 pt-4 pb-2 font-display font-semibold"><i class="ri-refresh-line text-lg text-neon"></i>Akan diperbarui <span class="text-sm font-normal text-mist">{{ $num($nChange) }}</span></h2>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[640px]">
                        <thead><tr><th class="a-th">Karyawan</th><th class="a-th">Seksi</th><th class="a-th">Baju</th><th class="a-th">Celana</th></tr></thead>
                        <tbody>
                            @foreach ($plan['change'] as $r)
                                <tr>
                                    <td class="a-td"><span class="block font-medium">{{ $r['user']->displayName() }}</span><span class="font-display text-xs text-mist">{{ $r['nrp'] }}</span></td>
                                    <td class="a-td text-fog">{{ $r['user']->department ?: '–' }}</td>
                                    <td class="a-td whitespace-nowrap">{!! $diff($r['user']->shirt_size, $r['new_shirt']) !!}</td>
                                    <td class="a-td whitespace-nowrap">{!! $diff($r['user']->pants_size, $r['new_pants']) !!}@if ($r['partial']) <i class="ri-information-line ml-1 text-info" title="Satu ukuran di file tidak terbaca — nilai lama dipertahankan"></i>@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        {{-- Kelompok lain (dilipat) --}}
        @foreach ($groups as $key => [$label, $icon, $color, $hint])
            @continue(! count($plan[$key]))
            <details class="a-card group overflow-hidden" @if ($key === 'missing' && count($plan[$key]) <= 15) open @endif>
                <summary class="flex cursor-pointer list-none items-center gap-3 px-5 py-4 [&::-webkit-details-marker]:hidden">
                    <i class="{{ $icon }} text-xl {{ $color }}"></i>
                    <span class="min-w-0 grow"><span class="block font-semibold">{{ $label }} <span class="font-normal text-mist">· {{ $num(count($plan[$key])) }}</span></span><span class="block text-xs text-mist">{{ $hint }}</span></span>
                    <i class="ri-arrow-down-s-line text-xl text-mist transition group-open:rotate-180"></i>
                </summary>
                <div class="max-h-[420px] overflow-auto border-t border-fg/[0.06]">
                    <table class="w-full min-w-[560px]">
                        <thead class="sticky top-0 bg-bench"><tr>
                            <th class="a-th">{{ $key === 'missing' ? 'NRP / nama di file' : 'Karyawan' }}</th>
                            @if (in_array($key, ['protected', 'same'], true)) <th class="a-th">Di AstoOne</th> @endif
                            <th class="a-th">{{ $key === 'same' ? 'Di file' : 'Isi file (baju · celana)' }}</th>
                        </tr></thead>
                        <tbody>
                            @foreach ($plan[$key] as $r)
                                <tr>
                                    <td class="a-td">
                                        @if ($key === 'missing')
                                            <span class="block font-display font-medium">{{ $r['nrp'] }}</span><span class="text-xs text-mist">{{ $r['name'] ?: '–' }}</span>
                                        @else
                                            <span class="block font-medium">{{ $r['user']->displayName() }}</span><span class="font-display text-xs text-mist">{{ $r['nrp'] }}</span>
                                        @endif
                                    </td>
                                    @if (in_array($key, ['protected', 'same'], true))
                                        <td class="a-td font-display">{{ $r['user']->shirt_size ?? '–' }} · {{ $r['user']->pants_size ?? '–' }}</td>
                                    @endif
                                    <td class="a-td font-display {{ $key === 'invalid' ? 'text-alarm-soft' : '' }}">{{ $r['shirt_raw'] !== '' ? $r['shirt_raw'] : '(kosong)' }} · {{ $r['pants_raw'] !== '' ? $r['pants_raw'] : '(kosong)' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @endforeach
    </div>
</x-layouts.admin>
