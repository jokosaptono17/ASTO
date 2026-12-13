<x-layouts.admin title="Ukuran seragam" subtitle="Ukuran baju & celana karyawan aktif — bahan pengadaan seragam">
@php
    $num = fn ($n) => number_format((int) $n, 0, ',', '.');
    $pct = $stats['total'] ? round($stats['complete'] / $stats['total'] * 100) : 0;
    $shirtMax = max(1, $shirtDist->max());
    // Celana: tampilkan rentang yang terpakai (bawaan 28–40 bila belum ada data)
    $usedPants = $pantsDist->filter()->keys();
    $pLo = $usedPants->isEmpty() ? 28 : max(\App\Services\Uniforms\UniformSizes::PANTS_MIN, min($usedPants->min(), 30) - 1);
    $pHi = $usedPants->isEmpty() ? 40 : min(\App\Services\Uniforms\UniformSizes::PANTS_MAX, max($usedPants->max(), 36) + 1);
    $pantsShown = $pantsDist->filter(fn ($n, $p) => $p >= $pLo && $p <= $pHi);
    $pantsMax = max(1, $pantsShown->max());
    $shirtFilled = $shirtDist->sum();
    $pantsFilled = $pantsDist->sum();
    $topShirt = $shirtFilled ? $shirtDist->sortDesc()->keys()->first() : null;
    $topPants = $pantsFilled ? $pantsDist->sortDesc()->keys()->first() : null;
    $sources = ['self' => ['ri-user-smile-line', 'Sendiri', 'text-neon'], 'admin' => ['ri-shield-user-line', 'Admin', 'text-info'], 'import' => ['ri-file-excel-2-line', 'Impor', 'text-fog']];
    $sizeFiltered = $f['status'] || $f['shirt'] || $f['pants'] || $f['source'];
@endphp
    <x-slot:actions>
        <a href="#impor" class="btn-ghost !min-h-11 text-sm xl:hidden"><i class="ri-upload-cloud-2-line text-lg text-neon"></i> Impor</a>
        <a href="{{ route('admin.uniforms.recap', request()->only('q', 'department')) }}" data-live-href="{{ route('admin.uniforms.recap') }}" class="btn-ghost !min-h-11 text-sm" title="Jumlah per ukuran per seksi"><i class="ri-file-chart-line text-lg text-neon"></i> Rekap pesanan</a>
        <a href="{{ route('admin.uniforms.export', request()->query()) }}" data-live-href="{{ route('admin.uniforms.export') }}" class="btn-ghost !min-h-11 text-sm"><i class="ri-file-excel-2-line text-lg text-neon"></i> Ekspor daftar</a>
    </x-slot:actions>

    <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_340px]">
        <div class="min-w-0" x-data="liveFilter()" @uniform-saved="run(0)">

            {{-- ===== Ringkasan: kelengkapan & sebaran ukuran ===== --}}
            <div id="seragam-ringkasan" data-live :class="busy && 'live-busy'">
                <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <button type="button" @click="set({ status: @js($f['status'] === 'lengkap' ? '' : 'lengkap') })" aria-pressed="{{ $f['status'] === 'lengkap' ? 'true' : 'false' }}"
                            class="a-card col-span-2 p-4 text-left transition hover:border-neon/40 lg:col-span-1 {{ $f['status'] === 'lengkap' ? '!border-neon/60' : '' }}">
                        <span class="flex items-center gap-2 text-sm text-mist"><i class="ri-checkbox-circle-line text-lg text-ok"></i>Lengkap</span>
                        <span class="mt-1 flex items-baseline gap-2"><span class="font-display text-3xl font-bold">{{ $pct }}%</span><span class="text-sm text-mist">{{ $num($stats['complete']) }} / {{ $num($stats['total']) }}</span></span>
                        <span class="mt-3 block h-1.5 overflow-hidden rounded-full bg-fg/[0.07]" role="img" aria-label="{{ $pct }}% lengkap"><span class="block h-full rounded-full bg-ok" style="width: {{ $pct }}%"></span></span>
                    </button>
                    <button type="button" @click="set({ status: @js($f['status'] === 'belum' ? '' : 'belum') })" aria-pressed="{{ $f['status'] === 'belum' ? 'true' : 'false' }}"
                            class="a-card p-4 text-left transition hover:border-hivis/40 {{ $f['status'] === 'belum' ? '!border-hivis/60' : '' }}">
                        <span class="flex items-center gap-2 text-sm text-mist"><i class="ri-error-warning-line text-lg text-hivis"></i>Belum diisi</span>
                        <span class="mt-1 block font-display text-3xl font-bold {{ $stats['missing'] ? 'text-hivis' : '' }}">{{ $num($stats['missing']) }}</span>
                        <span class="mt-1 block text-xs text-mist">baju & celana kosong</span>
                    </button>
                    <button type="button" @click="set({ status: @js($f['status'] === 'sebagian' ? '' : 'sebagian') })" aria-pressed="{{ $f['status'] === 'sebagian' ? 'true' : 'false' }}"
                            class="a-card p-4 text-left transition hover:border-info/40 {{ $f['status'] === 'sebagian' ? '!border-info/60' : '' }}">
                        <span class="flex items-center gap-2 text-sm text-mist"><i class="ri-contrast-2-line text-lg text-info"></i>Sebagian</span>
                        <span class="mt-1 block font-display text-3xl font-bold">{{ $num($stats['partial']) }}</span>
                        <span class="mt-1 block text-xs text-mist">baju atau celana saja</span>
                    </button>
                    <button type="button" @click="set({ sumber: @js($f['source'] === 'self' ? '' : 'self') })" aria-pressed="{{ $f['source'] === 'self' ? 'true' : 'false' }}"
                            class="a-card col-span-2 p-4 text-left transition hover:border-neon/40 lg:col-span-1 {{ $f['source'] === 'self' ? '!border-neon/60' : '' }}">
                        <span class="flex items-center gap-2 text-sm text-mist"><i class="ri-user-smile-line text-lg text-neon"></i>Diperbarui sendiri</span>
                        <span class="mt-1 block font-display text-3xl font-bold">{{ $num($stats['self']) }}</span>
                        <span class="mt-1 block text-xs text-mist">{{ $stats['selfRecent'] ? $num($stats['selfRecent']).' dalam 30 hari terakhir' : 'oleh karyawan lewat Profil' }}</span>
                    </button>
                </div>

                <div class="mt-3 grid gap-3 lg:grid-cols-[minmax(0,0.9fr)_minmax(0,1.4fr)]">
                    <section class="a-card p-4" aria-labelledby="dist-baju">
                        <div class="flex flex-wrap items-baseline gap-x-3">
                            <h2 id="dist-baju" class="mr-auto font-display font-semibold">Ukuran baju</h2>
                            <p class="text-xs text-mist">{{ $num($shirtFilled) }} terisi @if ($topShirt) · terbanyak <b class="text-fog">{{ $topShirt }}</b> @endif</p>
                        </div>
                        <div class="mt-4 flex h-40 items-end gap-1.5" role="group" aria-label="Saring menurut ukuran baju">
                            @foreach ($shirtDist as $size => $n)
                                @php $on = $f['shirt'] === $size; @endphp
                                <button type="button" class="dist-col h-full" aria-pressed="{{ $on ? 'true' : 'false' }}" @click="set({ baju: @js($on ? '' : $size) })"
                                        title="{{ $size }}: {{ $n }} orang" aria-label="Baju {{ $size }}: {{ $n }} orang">
                                    <span class="mt-auto font-display text-xs {{ $n ? 'text-fog' : 'text-mist/50' }}">{{ $n ?: '' }}</span>
                                    <span class="bar" style="height: {{ $n ? max(4, round($n / $shirtMax * 100)) : 2 }}%"></span>
                                    <span class="tick font-display text-xs font-semibold {{ $n ? 'text-fog' : 'text-mist/50' }}">{{ $size }}</span>
                                </button>
                            @endforeach
                        </div>
                    </section>
                    <section class="a-card p-4" aria-labelledby="dist-celana">
                        <div class="flex flex-wrap items-baseline gap-x-3">
                            <h2 id="dist-celana" class="mr-auto font-display font-semibold">Ukuran celana <span class="font-sans text-xs font-normal text-mist">inci</span></h2>
                            <p class="text-xs text-mist">{{ $num($pantsFilled) }} terisi @if ($topPants) · terbanyak <b class="text-fog">{{ $topPants }}</b> @endif</p>
                        </div>
                        <div class="-mx-1 overflow-x-auto px-1">
                            <div class="mt-4 flex h-40 items-end gap-1" style="min-width: {{ $pantsShown->count() * 22 }}px" role="group" aria-label="Saring menurut ukuran celana">
                                @foreach ($pantsShown as $size => $n)
                                    @php $on = $f['pants'] === $size; @endphp
                                    <button type="button" class="dist-col h-full" aria-pressed="{{ $on ? 'true' : 'false' }}" @click="set({ celana: @js($on ? '' : (string) $size) })"
                                            title="{{ $size }}: {{ $n }} orang" aria-label="Celana {{ $size }}: {{ $n }} orang">
                                        <span class="mt-auto font-display text-[11px] {{ $n ? 'text-fog' : 'text-mist/50' }}">{{ $n ?: '' }}</span>
                                        <span class="bar" style="height: {{ $n ? max(4, round($n / $pantsMax * 100)) : 2 }}%"></span>
                                        <span class="tick font-display text-[11px] font-semibold {{ $n ? 'text-fog' : 'text-mist/50' }}">{{ $size }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    </section>
                </div>
                <p class="mt-2 text-xs text-mist">Ketuk kotak atau batang untuk menyaring daftar. Angka di atas mengikuti pencarian & seksi yang dipilih.</p>
            </div>

            {{-- ===== Saringan ===== --}}
            <form x-ref="form" method="GET" action="{{ route('admin.uniforms.index') }}" class="a-card relative z-20 mt-5 mb-4 p-3 lg:sticky lg:top-[76px]" role="search" aria-label="Saring ukuran seragam">
                <div class="live-bar" x-show="busy" x-cloak aria-hidden="true"></div>
                <div class="flex flex-wrap items-center gap-2">
                    <div class="relative min-w-[200px] grow basis-64">
                        <i class="ri-search-line pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-lg text-mist" x-show="!busy"></i>
                        <i class="ri-loader-4-line pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 animate-spin text-lg text-neon" x-show="busy" x-cloak></i>
                        <input type="search" name="q" value="{{ $f['q'] }}" placeholder="Cari nama, NRP, atau jabatan" autocomplete="off" aria-label="Cari nama, NRP, atau jabatan"
                               class="field !rounded-xl !py-2.5 pl-10 text-sm" @keydown.escape="if ($el.value) { $el.value = ''; read(); run(0) }">
                    </div>
                    <button type="button" class="btn-ghost !min-h-[42px] !rounded-xl !px-3.5 text-sm lg:hidden" @click="more = !more" :aria-expanded="more">
                        <i class="ri-equalizer-line text-lg"></i> Saringan <span x-show="count" x-cloak class="grid h-5 min-w-5 place-items-center rounded-full bg-neon px-1 text-[11px] font-bold text-on-neon" x-text="count"></span>
                    </button>
                    <div class="contents" :class="more ? '' : 'max-lg:[&>*]:hidden'">
                        <select name="department" class="field !w-auto min-w-[150px] grow !rounded-xl !py-2.5 text-sm lg:grow-0" aria-label="Seksi">
                            <option value="">Semua seksi</option>
                            @foreach ($departments as $d)<option @selected($f['department'] === $d)>{{ $d }}</option>@endforeach
                            <option value="-" @selected($f['department'] === '-')>Tanpa seksi</option>
                        </select>
                        <select name="status" class="field !w-auto min-w-[130px] grow !rounded-xl !py-2.5 text-sm lg:grow-0" aria-label="Kelengkapan">
                            <option value="">Semua status</option>
                            <option value="lengkap" @selected($f['status'] === 'lengkap')>Lengkap</option>
                            <option value="sebagian" @selected($f['status'] === 'sebagian')>Sebagian</option>
                            <option value="belum" @selected($f['status'] === 'belum')>Belum diisi</option>
                        </select>
                        <select name="baju" class="field !w-auto min-w-[104px] grow !rounded-xl !py-2.5 text-sm lg:grow-0" aria-label="Ukuran baju">
                            <option value="">Baju</option>
                            @foreach (\App\Services\Uniforms\UniformSizes::SHIRT as $s)<option @selected($f['shirt'] === $s)>{{ $s }}</option>@endforeach
                        </select>
                        <select name="celana" class="field !w-auto min-w-[110px] grow !rounded-xl !py-2.5 text-sm lg:grow-0" aria-label="Ukuran celana">
                            <option value="">Celana</option>
                            @foreach (\App\Services\Uniforms\UniformSizes::pants() as $p)<option @selected($f['pants'] === $p)>{{ $p }}</option>@endforeach
                        </select>
                        <select name="sumber" class="field !w-auto min-w-[150px] grow !rounded-xl !py-2.5 text-sm lg:grow-0" aria-label="Sumber data">
                            <option value="">Semua sumber</option>
                            @foreach (\App\Services\Uniforms\UniformSizes::SOURCES as $k => $label)<option value="{{ $k }}" @selected($f['source'] === $k)>{{ ucfirst($label) }}</option>@endforeach
                        </select>
                    </div>
                    <noscript><button class="btn-neon !min-h-10 text-sm"><i class="ri-filter-3-line"></i> Terapkan</button></noscript>
                </div>
            </form>

            {{-- ===== Daftar karyawan ===== --}}
            <div id="seragam-hasil" data-live :class="busy && 'live-busy'" aria-live="polite">
                <div class="mb-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                    <span class="text-mist"><b class="font-display text-ink">{{ $num($users->total()) }}</b> karyawan</span>
                    @if ($f['q'] !== '' || $f['department'] !== '' || $sizeFiltered)
                        <button type="button" @click="reset()" class="inline-flex items-center gap-1 text-xs font-semibold text-neon hover:underline"><i class="ri-close-line"></i>Hapus saringan</button>
                    @endif
                </div>
                <div class="a-card overflow-hidden">
                    <div class="hidden grid-cols-[minmax(0,1.5fr)_minmax(0,1.1fr)_64px_64px_minmax(0,0.9fr)_36px] gap-x-4 px-4 py-3 text-xs font-semibold text-mist lg:grid" aria-hidden="true">
                        <span>Karyawan</span><span>Seksi</span><span>Baju</span><span>Celana</span><span>Diperbarui</span><span></span>
                    </div>
                    <ul>
                        @forelse ($users as $u)
                            @php $src = $sources[$u->sizes_source] ?? null; @endphp
                            <li x-data="uniformRow(@js(['url' => route('admin.uniforms.update', $u), 'name' => $u->displayName(), 'shirt' => $u->shirt_size, 'pants' => $u->pants_size]))"
                                @keydown.escape="cancel()"
                                class="grid grid-cols-[minmax(0,1fr)_auto_auto_auto] items-center gap-x-3 gap-y-3 border-t border-fg/[0.06] px-4 py-3 first:border-t-0 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1.1fr)_64px_64px_minmax(0,0.9fr)_36px] lg:gap-x-4 lg:first:border-t"
                                :class="edit && 'bg-neon/[0.04]'">
                                <div class="min-w-0 leading-tight">
                                    <p class="truncate font-semibold">{{ $u->displayName() }}</p>
                                    <p class="truncate text-xs text-mist"><span class="font-display">{{ $u->nrp }}</span>@if ($u->position) · {{ $u->position }}@endif<span class="lg:hidden">@if ($u->department) · {{ $u->department }}@endif</span></p>
                                </div>
                                <p class="hidden truncate text-sm text-fog lg:block">{{ $u->department ?: '–' }}</p>
                                <div><span class="sr-only">Baju </span>@if ($u->shirt_size)<span class="size-chip">{{ $u->shirt_size }}</span>@else<span class="text-xs font-semibold text-hivis">Belum</span>@endif</div>
                                <div><span class="sr-only">Celana </span>@if ($u->pants_size)<span class="size-chip">{{ $u->pants_size }}</span>@else<span class="text-xs font-semibold text-hivis">Belum</span>@endif</div>
                                <p class="hidden min-w-0 truncate text-xs text-mist lg:block">
                                    @if ($src && $u->sizes_updated_at)
                                        <i class="{{ $src[0] }} {{ $src[2] }}"></i> {{ $src[1] }} · <span title="{{ $u->sizes_updated_at->format('d/m/Y H:i') }}">{{ $u->sizes_updated_at->isToday() ? 'hari ini' : $u->sizes_updated_at->locale('id')->translatedFormat($u->sizes_updated_at->isCurrentYear() ? 'j M' : 'j M Y') }}</span>
                                    @else – @endif
                                </p>
                                <button type="button" class="icon-btn" @click="edit ? cancel() : open()" :aria-expanded="edit" aria-label="Ubah ukuran {{ $u->displayName() }}" title="Ubah ukuran">
                                    <i class="text-lg" :class="edit ? 'ri-close-line' : 'ri-pencil-line'"></i>
                                </button>

                                <div x-show="edit" x-cloak class="col-span-full flex flex-wrap items-end gap-3 rounded-xl border border-fg/[0.08] bg-bench p-3">
                                    <label class="w-28"><span class="mb-1 block text-xs font-semibold text-mist">Baju</span>
                                        <select x-ref="shirt" x-model="shirt" class="field !rounded-xl !py-2 font-display text-sm">
                                            <option value="">–</option>
                                            @foreach (\App\Services\Uniforms\UniformSizes::SHIRT as $s)<option>{{ $s }}</option>@endforeach
                                        </select>
                                    </label>
                                    <label class="w-28"><span class="mb-1 block text-xs font-semibold text-mist">Celana (inci)</span>
                                        <select x-model="pants" class="field !rounded-xl !py-2 font-display text-sm">
                                            <option value="">–</option>
                                            @foreach (\App\Services\Uniforms\UniformSizes::pants() as $p)<option>{{ $p }}</option>@endforeach
                                        </select>
                                    </label>
                                    @if ($u->sizes_source === 'self')
                                        <p class="basis-full text-xs text-mist sm:order-last"><i class="ri-information-line text-info"></i> Ukuran ini diisi sendiri oleh karyawan.</p>
                                    @endif
                                    <div class="ml-auto flex gap-2">
                                        <button type="button" @click="cancel()" class="btn-ghost !min-h-10 text-sm">Batal</button>
                                        <button type="button" @click="save()" :disabled="saving" class="btn-neon !min-h-10 text-sm"><i class="text-lg" :class="saving ? 'ri-loader-4-line animate-spin' : 'ri-save-3-line'"></i> Simpan</button>
                                    </div>
                                </div>
                            </li>
                        @empty
                            <li class="px-4 py-14 text-center">
                                <i class="ri-shirt-line text-4xl text-mist/60"></i>
                                <p class="mt-2 font-semibold">Tidak ada karyawan yang cocok</p>
                                <p class="text-sm text-mist">Ubah kata kunci atau saringan.</p>
                            </li>
                        @endforelse
                    </ul>
                </div>
                <div class="mt-4">{{ $users->links('admin.pagination') }}</div>
            </div>
        </div>

        {{-- ===== Panel samping: pengaturan & impor ===== --}}
        <aside class="space-y-5 self-start xl:sticky xl:top-24">
            <form method="POST" action="{{ route('admin.uniforms.settings') }}" class="a-card space-y-4 p-5" x-data="{ on: @js($settings['open']) }">
                @csrf
                <div>
                    <h2 class="font-display text-lg font-semibold">Pembaruan oleh karyawan</h2>
                    <p class="mt-0.5 text-xs text-mist">Karyawan mengisi ukuran sendiri di menu Profil.</p>
                </div>
                <label class="flex cursor-pointer items-center gap-3 rounded-xl bg-fg/[0.04] p-3">
                    <span class="min-w-0 grow">
                        <span class="block text-sm font-semibold" x-text="on ? 'Dibuka' : 'Ditutup'">{{ $settings['open'] ? 'Dibuka' : 'Ditutup' }}</span>
                        <span class="block text-xs text-mist" x-text="on ? 'Karyawan bisa mengubah ukurannya' : 'Hanya admin yang bisa mengubah'"></span>
                    </span>
                    <input type="checkbox" name="uniform_open" value="1" x-model="on" class="peer sr-only" @checked($settings['open'])>
                    <span class="relative h-6 w-11 shrink-0 rounded-full bg-fg/20 transition peer-checked:bg-neon peer-focus-visible:ring-4 peer-focus-visible:ring-neon/25 after:absolute after:top-0.5 after:left-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow after:transition peer-checked:after:translate-x-5" aria-hidden="true"></span>
                </label>
                @if ($settings['open'] && ! $open)
                    <p class="flex items-start gap-2 rounded-xl bg-hivis/10 p-3 text-xs text-hivis"><i class="ri-time-line text-base"></i>Batas waktu sudah lewat, karyawan tidak bisa mengubah lagi. Ubah atau kosongkan batas waktu untuk membuka kembali.</p>
                @endif
                <div>
                    <label class="label" for="uniform_deadline">Batas waktu <span class="font-normal text-mist">(opsional)</span></label>
                    <input id="uniform_deadline" name="uniform_deadline" type="date" value="{{ old('uniform_deadline', $settings['deadline']) }}" class="field !py-2">
                    @error('uniform_deadline') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label" for="uniform_note">Catatan untuk karyawan <span class="font-normal text-mist">(opsional)</span></label>
                    <input id="uniform_note" name="uniform_note" value="{{ old('uniform_note', $settings['note']) }}" maxlength="160" class="field !py-2" placeholder="Pengadaan seragam 2027">
                    <p class="mt-1 text-xs text-mist">Tampil di kartu ukuran seragam pada Profil.</p>
                </div>
                <button class="btn-ghost w-full !min-h-11 text-sm"><i class="ri-save-3-line text-lg"></i> Simpan pengaturan</button>
            </form>

            <form method="POST" action="{{ route('admin.uniforms.import') }}" enctype="multipart/form-data" class="a-card scroll-mt-24 space-y-4 p-5" x-data="{ name: '' }" id="impor">
                @csrf
                <div>
                    <h2 class="font-display text-lg font-semibold">Impor Data Seragam</h2>
                    <p class="mt-0.5 text-xs text-mist">Ambil ukuran dari file Excel seragam. Anda melihat pratinjau dulu sebelum ada yang disimpan.</p>
                </div>
                <label class="flex cursor-pointer flex-col items-center gap-1 rounded-2xl border border-dashed border-fg/20 px-4 py-6 text-center transition hover:border-neon/50 hover:bg-neon/[0.03]" :class="name && '!border-neon/60 bg-neon/[0.05]'">
                    <i class="text-3xl" :class="name ? 'ri-file-excel-2-line text-neon' : 'ri-upload-cloud-2-line text-mist'"></i>
                    <span class="max-w-full truncate text-sm font-semibold" x-text="name || 'Pilih file .xlsx'">Pilih file .xlsx</span>
                    <span class="text-xs text-mist" x-show="!name">maks. 10 MB</span>
                    <input type="file" name="file" accept=".xlsx,.csv" required class="sr-only" @change="name = $event.target.files[0]?.name || ''">
                </label>
                @error('file') <p class="error"><i class="ri-error-warning-line mt-0.5"></i>{{ $message }}</p> @enderror
                <ul class="space-y-1.5 text-xs text-fog">
                    <li class="flex gap-2"><i class="ri-microsoft-line text-info"></i><span>Di Excel Online: <b>File → Buat salinan → Unduh salinan</b>.</span></li>
                    <li class="flex gap-2"><i class="ri-table-line text-info"></i><span>Sheet <b>Data Seragam</b>: NRP di kolom B, ukuran baju H, celana I (dikenali dari judul kolom).</span></li>
                    <li class="flex gap-2"><i class="ri-shield-check-line text-info"></i><span>File tidak disimpan di server.</span></li>
                </ul>
                <button class="btn-neon w-full !min-h-11 text-sm"><i class="ri-eye-line text-lg"></i> Pratinjau impor</button>
                @if ($lastImport)
                    <p class="border-t border-fg/[0.06] pt-3 text-xs text-mist"><i class="ri-history-line"></i> Terakhir {{ $lastImport->created_at->locale('id')->translatedFormat('j M Y, H:i') }}{{ $lastImport->user ? ' oleh '.$lastImport->user->displayName() : '' }} — {{ \Illuminate\Support\Str::after($lastImport->description, ': ') }}</p>
                @endif
            </form>
        </aside>
    </div>
</x-layouts.admin>
