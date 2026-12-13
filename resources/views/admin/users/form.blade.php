<x-layouts.admin :title="$user->exists ? 'Ubah pengguna' : 'Tambah pengguna'">
    <form method="POST" action="{{ $user->exists ? route('admin.users.update', $user) : route('admin.users.store') }}" class="max-w-2xl space-y-5">
        @csrf
        @if ($user->exists) @method('PUT') @endif
        <section class="a-card grid gap-5 p-5 sm:grid-cols-2">
            <div>
                <label class="label" for="nrp">NRP</label>
                <input id="nrp" name="nrp" value="{{ old('nrp', $user->nrp) }}" required maxlength="30" class="field font-display uppercase">
            </div>
            <div>
                <label class="label" for="name">Nama lengkap</label>
                <input id="name" name="name" value="{{ old('name', $user->name) }}" required maxlength="120" class="field">
                <p class="mt-1 text-xs text-mist">Nama depan dipakai untuk verifikasi saat aktivasi.</p>
            </div>
            <div>
                <label class="label" for="department">Departemen</label>
                <input id="department" name="department" value="{{ old('department', $user->department) }}" maxlength="100" class="field">
            </div>
            <div>
                <label class="label" for="position">Jabatan</label>
                <input id="position" name="position" value="{{ old('position', $user->position) }}" maxlength="100" class="field">
            </div>
            <div>
                <label class="label" for="phone">No HP</label>
                <input id="phone" name="phone" value="{{ old('phone', $user->phone) }}" maxlength="30" inputmode="tel" class="field">
            </div>
            <div>
                <label class="label" for="grade">Grade</label>
                <input id="grade" name="grade" value="{{ old('grade', $user->grade) }}" maxlength="10" class="field" placeholder="M7">
            </div>
            <div>
                <label class="label" for="supervisor">GL wali</label>
                <input id="supervisor" name="supervisor" value="{{ old('supervisor', $user->supervisor) }}" maxlength="120" class="field" placeholder="Nama GL wali">
                @if ($user->exists && $user->supervisor)
                    <p class="mt-1 text-xs {{ $user->supervisor_nrp ? 'text-neon' : 'text-hivis' }}">{{ $user->supervisor_nrp ? 'Tercocokkan dengan NRP '.$user->supervisor_nrp : 'Belum cocok dengan karyawan terdaftar — periksa ejaan nama' }}</p>
                @endif
            </div>
            <div>
                <label class="label" for="location">Lokasi / area</label>
                <input id="location" name="location" value="{{ old('location', $user->location) }}" maxlength="100" class="field" placeholder="WS25, Pitstop 40, Embung…">
            </div>
            <div>
                <label class="label" for="program">Program</label>
                <input id="program" name="program" value="{{ old('program', $user->program) }}" maxlength="20" class="field" placeholder="IDP / MAP">
            </div>
            <div>
                <label class="label" for="role">Peran</label>
                <select id="role" name="role" class="field">
                    @foreach (\App\Models\User::ROLES as $k => $l) <option value="{{ $k }}" @selected(old('role', $user->role) === $k)>{{ $l }}</option> @endforeach
                </select>
                <p class="mt-1 text-xs text-mist">Admin SHE: kelola kampanye & pengumuman. Administrator: semua menu.</p>
            </div>
            <fieldset class="grid gap-4 rounded-2xl border border-fg/[0.08] p-4 sm:col-span-2 sm:grid-cols-2">
                <legend class="flex items-center gap-2 px-1 text-sm font-semibold"><i class="ri-shirt-line text-lg text-neon"></i>Ukuran seragam</legend>
                <div>
                    <label class="label" for="shirt_size">Baju</label>
                    <select id="shirt_size" name="shirt_size" class="field font-display">
                        <option value="">Belum diisi</option>
                        @foreach (\App\Services\Uniforms\UniformSizes::SHIRT as $s) <option value="{{ $s }}" @selected(old('shirt_size', $user->shirt_size) === $s)>{{ $s }}</option> @endforeach
                    </select>
                    @error('shirt_size') <p class="error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="label" for="pants_size">Celana <span class="font-normal text-mist">(lingkar pinggang, inci)</span></label>
                    <select id="pants_size" name="pants_size" class="field font-display">
                        <option value="">Belum diisi</option>
                        @foreach (\App\Services\Uniforms\UniformSizes::pants() as $p) <option value="{{ $p }}" @selected((string) old('pants_size', $user->pants_size) === (string) $p)>{{ $p }}</option> @endforeach
                    </select>
                    @error('pants_size') <p class="error">{{ $message }}</p> @enderror
                </div>
                @if ($user->sizes_updated_at)
                    <p class="text-xs text-mist sm:col-span-2">{{ ucfirst(\App\Services\Uniforms\UniformSizes::SOURCES[$user->sizes_source] ?? 'diperbarui') }} {{ $user->sizes_updated_at->locale('id')->translatedFormat('j M Y, H:i') }}</p>
                @endif
            </fieldset>
            <label class="flex items-center gap-3 rounded-2xl bg-fg/[0.03] p-3.5 text-sm sm:col-span-2">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $user->is_active)) class="h-5 w-5 accent-neon">
                <span><span class="block font-semibold">Aktif</span><span class="text-mist">Matikan untuk karyawan mutasi/resign — tidak bisa masuk lagi</span></span>
            </label>
        </section>
        @if ($user->exists)
            <p class="text-sm text-mist">Status: {{ $user->isActivated() ? 'sudah aktivasi '.$user->activated_at?->locale('id')->translatedFormat('j M Y') : 'belum aktivasi' }} · masuk terakhir {{ $user->last_login_at?->locale('id')->diffForHumans() ?? '–' }}</p>
        @endif
        <div class="flex gap-3">
            <button class="btn-neon"><i class="ri-save-3-line text-lg"></i> Simpan</button>
            <a href="{{ route('admin.users.index') }}" class="btn-ghost">Batal</a>
        </div>
    </form>
    @if ($user->exists && ! $user->is(auth()->user()))
        <form method="POST" action="{{ route('admin.users.destroy', $user) }}" class="mt-8 max-w-2xl border-t border-fg/[0.06] pt-5" onsubmit="return confirm('Hapus {{ $user->displayName() }}? Riwayat kunjungannya ikut dianonimkan.')">
            @csrf @method('DELETE')
            <button class="inline-flex items-center gap-2 text-sm font-semibold text-alarm-soft"><i class="ri-delete-bin-line text-lg"></i> Hapus pengguna</button>
        </form>
    @endif
</x-layouts.admin>
