<x-layouts.portal title="Profil">
    @include('portal._topbar', ['heading' => 'Profil'])

    <div class="space-y-5 px-4 lg:grid lg:grid-cols-[420px_minmax(0,1fr)] lg:items-start lg:gap-8 lg:space-y-0 lg:px-0">
        <div class="space-y-5">
        {{-- Kartu identitas --}}
        <section class="relative overflow-hidden rounded-[26px] border border-neon/20 bg-gradient-to-br from-ridge via-bench to-pit p-5">
            <x-contour class="absolute -top-6 -right-16 h-48 w-80 opacity-50" />
            <div class="relative flex items-center gap-4">
                <span class="grid h-16 w-16 shrink-0 place-items-center rounded-2xl bg-neon font-display text-2xl font-bold text-on-neon">{{ $user->initials() }}</span>
                <div class="min-w-0">
                    <p class="truncate font-display text-xl font-semibold">{{ $user->displayName() }}</p>
                    <p class="font-display text-neon-soft">{{ $user->nrp }}</p>
                </div>
            </div>
            <dl class="relative mt-5 grid grid-cols-2 gap-3 text-sm">
                <div><dt class="text-mist">Seksi</dt><dd class="mt-0.5 font-semibold">{{ $user->department ?: '–' }}</dd></div>
                <div><dt class="text-mist">Jabatan</dt><dd class="mt-0.5 font-semibold">{{ $user->position ?: '–' }}</dd></div>
                @if ($user->grade && ! str_contains((string) $user->position, $user->grade))
                    <div><dt class="text-mist">Grade</dt><dd class="mt-0.5 font-semibold">{{ $user->grade }}</dd></div>
                @endif
                @if ($user->supervisor)
                    <div><dt class="text-mist">GL wali</dt><dd class="mt-0.5 font-semibold">{{ \Illuminate\Support\Str::title(\Illuminate\Support\Str::lower($user->supervisor)) }}</dd></div>
                @endif
                @if ($user->location)
                    <div><dt class="text-mist">Lokasi</dt><dd class="mt-0.5 font-semibold">{{ $user->location }}</dd></div>
                @endif
                @if ($user->program)
                    <div><dt class="text-mist">Program</dt><dd class="mt-0.5 font-semibold">{{ $user->program }}</dd></div>
                @endif
                <div><dt class="text-mist">Aplikasi dibuka</dt><dd class="mt-0.5 font-display text-lg font-semibold">{{ number_format($visitCount, 0, ',', '.') }}</dd></div>
                <div><dt class="text-mist">Favorit</dt><dd class="mt-0.5 font-display text-lg font-semibold">{{ $favoriteCount }}</dd></div>
            </dl>
        </section>

        {{-- Ukuran seragam --}}
        @php
            $sizeErr = $errors->hasAny(['shirt_size', 'pants_size']);
            $complete = $user->hasUniformSizes();
            $source = \App\Services\Uniforms\UniformSizes::SOURCES[$user->sizes_source] ?? null;
        @endphp
        <section id="seragam" class="scroll-mt-24 rounded-2xl border {{ $complete || ! $uniform['open'] ? 'border-fg/[0.06]' : 'border-hivis/30' }} bg-bench"
                 x-data="{ edit: {{ $sizeErr || (! $complete && $uniform['open'] && request()->has('seragam')) ? 'true' : 'false' }} }" aria-labelledby="seragam-title">
            <div class="flex items-start gap-3 p-4 pb-3">
                <i class="ri-shirt-line text-2xl text-neon"></i>
                <div class="min-w-0 grow">
                    <p id="seragam-title" class="font-semibold">Ukuran seragam</p>
                    <p class="text-sm text-mist">Dipakai admin untuk pengadaan seragam kerja.</p>
                </div>
                @if ($complete)
                    <span class="chip-tayang shrink-0"><i class="ri-check-line"></i>Lengkap</span>
                @else
                    <span class="chip-penting shrink-0">{{ $user->shirt_size || $user->pants_size ? 'Belum lengkap' : 'Belum diisi' }}</span>
                @endif
            </div>

            <div class="grid grid-cols-2 gap-3 px-4">
                <div class="size-tag" @if (! $user->shirt_size) data-empty @endif>
                    <p class="text-xs text-mist">Baju</p>
                    <p class="mt-0.5 font-display text-4xl leading-none font-bold {{ $user->shirt_size ? '' : 'text-mist/60' }}">{{ $user->shirt_size ?? '–' }}</p>
                </div>
                <div class="size-tag" @if (! $user->pants_size) data-empty @endif>
                    <p class="text-xs text-mist">Celana</p>
                    <p class="mt-0.5 font-display text-4xl leading-none font-bold {{ $user->pants_size ? '' : 'text-mist/60' }}">{{ $user->pants_size ?? '–' }}@if ($user->pants_size)<span class="ml-1 font-sans text-sm font-medium text-mist">inci</span>@endif</p>
                </div>
            </div>

            <div class="space-y-1 px-4 pt-3 text-xs text-mist">
                @if ($user->sizes_updated_at && $source)
                    <p><i class="ri-history-line"></i> {{ ucfirst($source) }} · {{ $user->sizes_updated_at->locale('id')->translatedFormat('j M Y') }}</p>
                @endif
                @if ($uniform['note'])
                    <p class="text-fog"><i class="ri-information-line text-info"></i> {{ $uniform['note'] }}</p>
                @endif
                @if ($uniform['open'] && $uniform['deadline'])
                    <p><i class="ri-time-line"></i> Bisa diubah sampai {{ $uniform['deadline']->locale('id')->translatedFormat('j F Y') }}</p>
                @endif
            </div>

            @if ($uniform['open'])
                <div class="p-4" x-show="!edit">
                    <button type="button" @click="edit = true; $nextTick(() => $refs.sizeForm.querySelector('input:checked, input')?.focus({ preventScroll: true }))" class="{{ $complete ? 'btn-ghost' : 'btn-neon' }} w-full !min-h-11 text-sm">
                        <i class="ri-ruler-line text-lg"></i> {{ $complete ? 'Perbarui ukuran' : 'Isi ukuran seragam' }}
                    </button>
                </div>
                <form x-ref="sizeForm" x-show="edit" x-cloak method="POST" action="{{ route('profile.sizes') }}" class="mt-3 space-y-5 border-t border-fg/[0.06] p-4">
                    @csrf @method('PATCH')
                    <fieldset>
                        <legend class="label">Ukuran baju</legend>
                        <div class="grid grid-cols-5 gap-2">
                            @foreach (\App\Services\Uniforms\UniformSizes::SHIRT as $s)
                                <label class="size-opt">
                                    <input type="radio" name="shirt_size" value="{{ $s }}" class="sr-only" @checked(old('shirt_size', $user->shirt_size) === $s) required>
                                    {{ $s }}
                                </label>
                            @endforeach
                        </div>
                        @error('shirt_size') <p class="error"><i class="ri-error-warning-line mt-0.5"></i>{{ $message }}</p> @enderror
                    </fieldset>
                    <fieldset>
                        <legend class="label">Ukuran celana <span class="font-normal text-mist">· lingkar pinggang dalam inci</span></legend>
                        <div class="grid grid-cols-5 gap-2 sm:grid-cols-7 lg:grid-cols-5">
                            @foreach (\App\Services\Uniforms\UniformSizes::pants() as $p)
                                <label class="size-opt">
                                    <input type="radio" name="pants_size" value="{{ $p }}" class="sr-only" @checked((string) old('pants_size', $user->pants_size) === (string) $p) required>
                                    {{ $p }}
                                </label>
                            @endforeach
                        </div>
                        @error('pants_size') <p class="error"><i class="ri-error-warning-line mt-0.5"></i>{{ $message }}</p> @enderror
                    </fieldset>
                    <p class="rounded-xl bg-fg/[0.04] p-3 text-xs text-fog"><i class="ri-lightbulb-line text-hivis"></i> Ragu? Samakan dengan seragam yang paling pas Anda pakai sekarang. Ukuran celana tertulis di label dalam pinggang.</p>
                    <div class="flex gap-3">
                        <button class="btn-neon grow !min-h-11 text-sm"><i class="ri-save-3-line text-lg"></i> Simpan ukuran</button>
                        <button type="button" @click="edit = false" class="btn-ghost !min-h-11 text-sm">Batal</button>
                    </div>
                </form>
            @else
                <p class="m-4 flex items-start gap-2 rounded-xl bg-fg/[0.04] p-3 text-xs text-fog"><i class="ri-lock-line text-base text-mist"></i>Pembaruan ukuran sedang ditutup. Bila ukuran Anda salah, hubungi admin.</p>
            @endif
        </section>

        {{-- Ringkasan MekanikPintar (bila LMS tersambung) --}}
        @if ($lms)
            <section class="rounded-2xl border border-fg/[0.06] bg-bench">
                <div class="grid grid-cols-3 text-center">
                    <div class="py-3"><p class="font-display text-2xl font-bold text-neon">{{ number_format($lms['points'], 0, ',', '.') }}</p><p class="text-xs text-mist">Poin LMS</p></div>
                    <div class="border-x border-fg/[0.06] py-3"><p class="font-display text-2xl font-bold">{{ $lms['training_count'] }}</p><p class="text-xs text-mist">Training</p></div>
                    <div class="py-3"><p class="font-display text-2xl font-bold">{{ $lms['certificate_count'] }}</p><p class="text-xs text-mist">Sertifikat</p></div>
                </div>
                @if ($lms['trainings'])
                    <ul class="border-t border-fg/[0.06] px-4 py-2">
                        @foreach (array_slice($lms['trainings'], 0, 3) as $t)
                            <li class="flex items-center gap-3 py-1.5 text-sm">
                                <i class="ri-graduation-cap-line text-lg text-neon"></i>
                                <span class="min-w-0 grow truncate">{{ $t['name'] }}</span>
                                <span class="shrink-0 text-xs text-mist">{{ $t['date'] ? \Illuminate\Support\Carbon::parse($t['date'])->locale('id')->translatedFormat('M Y') : '' }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <button type="button" x-data @click="$dispatch('mentari-open', { ask: 'training saya' })" class="flex w-full items-center justify-center gap-2 border-t border-fg/[0.06] py-3 text-sm font-semibold text-neon-soft">
                    <i class="ri-chat-smile-3-line text-lg"></i> Lihat semua lewat Mentari
                </button>
            </section>
        @endif

        </div>
        <div class="space-y-5">
        @if ($menteeCount)
            <button type="button" x-data @click="$dispatch('mentari-open', { ask: 'mekanik asuh saya' })" class="flex w-full items-center gap-3 rounded-2xl border border-fg/[0.06] bg-bench p-4 text-left">
                <i class="ri-team-line text-2xl text-neon"></i>
                <span class="grow"><span class="block font-semibold">Mekanik asuh</span><span class="text-sm text-mist">{{ $menteeCount }} mekanik dengan Anda sebagai GL wali</span></span>
                <i class="ri-arrow-right-s-line text-xl text-mist"></i>
            </button>
        @endif

        @can('manage-content')
            <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-3 rounded-2xl border border-hivis/30 bg-hivis/[0.07] p-4">
                <i class="ri-dashboard-3-line text-2xl text-hivis"></i>
                <span class="grow"><span class="block font-semibold">Panel admin</span><span class="text-sm text-mist">{{ $user->roleLabel() }} · kelola konten portal</span></span>
                <i class="ri-arrow-right-s-line text-xl text-mist"></i>
            </a>
        @elsecan('host-attendance')
            <a href="{{ route('admin.attendance.index') }}" class="flex items-center gap-3 rounded-2xl border border-hivis/30 bg-hivis/[0.07] p-4">
                <i class="ri-qr-code-line text-2xl text-hivis"></i>
                <span class="grow"><span class="block font-semibold">Panel absensi</span><span class="text-sm text-mist">Buat sesi P5M / safety talk & lihat rekap</span></span>
                <i class="ri-arrow-right-s-line text-xl text-mist"></i>
            </a>
        @endcan

        <a href="{{ route('points.index') }}" class="flex items-center gap-3 rounded-2xl border border-hivis/25 bg-hivis/[0.05] p-4">
            <x-coin :size="28" />
            <span class="grow"><span class="block font-semibold">Poin HEBAT</span><span class="text-sm text-mist">Saldo, riwayat, kupon & katalog hadiah</span></span>
            <span class="font-display font-bold text-gold">{{ number_format(auth()->user()->points_balance, 0, ',', '.') }}</span>
            <i class="ri-arrow-right-s-line text-xl text-mist"></i>
        </a>

        <a href="{{ route('attendance.history') }}" class="flex items-center gap-3 rounded-2xl border border-fg/[0.06] bg-bench p-4">
            <i class="ri-calendar-check-line text-2xl text-neon"></i>
            <span class="grow"><span class="block font-semibold">Riwayat absensi</span><span class="text-sm text-mist">P5M, safety talk, dan kegiatan lain</span></span>
            <i class="ri-arrow-right-s-line text-xl text-mist"></i>
        </a>

        <a href="{{ route('exams.index') }}" class="flex items-center gap-3 rounded-2xl border border-fg/[0.06] bg-bench p-4">
            <i class="ri-medal-2-line text-2xl text-hivis"></i>
            <span class="grow"><span class="block font-semibold">Ujian saya</span><span class="text-sm text-mist">Masuk dengan kode & riwayat nilai</span></span>
            <i class="ri-arrow-right-s-line text-xl text-mist"></i>
        </a>

        {{-- Tema tampilan --}}
        <section class="rounded-2xl border border-fg/[0.06] bg-bench p-4" aria-labelledby="tema-title">
            <div class="mb-3 flex items-center gap-3">
                <i class="ri-palette-line text-2xl text-neon"></i>
                <div class="grow"><p id="tema-title" class="font-semibold">Tampilan</p><p class="text-sm text-mist">Pilih tema yang nyaman. Tersimpan di HP ini.</p></div>
            </div>
            <x-theme-picker />
        </section>

        {{-- Pasang aplikasi --}}
        <section x-data class="rounded-2xl border border-fg/[0.06] bg-bench p-4">
            <div class="flex items-center gap-3">
                <i class="ri-smartphone-line text-2xl text-neon"></i>
                <div class="grow">
                    <p class="font-semibold">Aplikasi di HP</p>
                    <p class="text-sm text-mist" x-show="$store.install.installed">Sudah terpasang. Buka dari ikon {{ $siteName }} di layar utama.</p>
                    <p class="text-sm text-mist" x-show="!$store.install.installed && $store.install.ios" x-cloak>Safari → tombol Bagikan → Tambah ke Layar Utama.</p>
                    <p class="text-sm text-mist" x-show="!$store.install.installed && !$store.install.ios" x-cloak>Chrome → menu ⋮ → Instal aplikasi.</p>
                </div>
                <button x-show="$store.install.prompt && !$store.install.installed" x-cloak type="button" @click="$store.install.run()" class="btn-neon !min-h-10 !px-4 text-sm">Pasang</button>
            </div>
        </section>

        {{-- Ganti PIN --}}
        <section x-data="{ open: {{ $errors->hasAny(['current_pin', 'pin', 'pin_confirmation']) ? 'true' : 'false' }} }" class="rounded-2xl border border-fg/[0.06] bg-bench">
            <button type="button" @click="open = !open" :aria-expanded="open" class="flex w-full items-center gap-3 p-4 text-left">
                <i class="ri-lock-password-line text-2xl text-neon"></i>
                <span class="grow font-semibold">Ganti PIN</span>
                <i class="ri-arrow-down-s-line text-xl text-mist transition" :class="open && 'rotate-180'"></i>
            </button>
            <form x-show="open" x-cloak method="POST" action="{{ route('profile.pin') }}" class="space-y-4 border-t border-fg/[0.06] p-4">
                @csrf @method('PUT')
                @foreach (['current_pin' => 'PIN lama', 'pin' => 'PIN baru', 'pin_confirmation' => 'Ulangi PIN baru'] as $field => $label)
                    <div>
                        <label class="label" for="{{ $field }}">{{ $label }}</label>
                        <input id="{{ $field }}" name="{{ $field }}" type="password" inputmode="numeric" pattern="\d{6}" maxlength="6" required
                               autocomplete="{{ $field === 'current_pin' ? 'current-password' : 'new-password' }}" class="field font-display text-xl tracking-[.5em]">
                        @error($field) <p class="error"><i class="ri-error-warning-line mt-0.5"></i>{{ $message }}</p> @enderror
                    </div>
                @endforeach
                <button class="btn-neon w-full">Simpan PIN baru</button>
            </form>
        </section>

        <x-wa-help class="w-full" :text="'Halo Admin AstoOne, saya butuh bantuan. Nama: '.$user->name.' NRP: '.$user->nrp">Hubungi admin</x-wa-help>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button class="btn-ghost w-full text-alarm-soft"><i class="ri-logout-box-r-line text-lg"></i> Keluar</button>
        </form>

        <p class="pt-2 pb-4 text-center text-xs text-mist/60">{{ $siteName }} · {{ \App\Models\Setting::get('slogan') }}</p>
        </div>
    </div>
</x-layouts.portal>
