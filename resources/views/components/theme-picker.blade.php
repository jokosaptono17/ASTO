{{-- Pilihan tema dengan pratinjau kecil (halaman Profil & Pengaturan). Disimpan di HP ini. --}}
@props(['compact' => false])
@php
    // Warna pratinjau sengaja tetap (bukan token) agar tiap kartu menampilkan temanya sendiri
    $swatch = [
        'light' => ['#eef2f8', '#ffffff', '#0a6fd6', '#0c1528'],
        'dark' => ['#070b14', '#141c2e', '#46c3ff', '#e9eef9'],
        'night' => ['#000000', '#161411', '#ffb15c', '#ebe1d1'],
    ];
@endphp
<div {{ $attributes->merge(['class' => 'grid grid-cols-4 gap-2']) }} x-data role="radiogroup" aria-label="Tema tampilan">
    @foreach (['system' => 'Otomatis', 'light' => 'Terang', 'dark' => 'Gelap', 'night' => 'Malam'] as $id => $label)
        <button type="button" role="radio" class="theme-opt" :aria-checked="$store.theme.mode === @js($id)" @click="$store.theme.set(@js($id))">
            <span class="theme-swatch" aria-hidden="true">
                @if ($id === 'system')
                    <span class="absolute inset-0" style="background: linear-gradient(135deg, {{ $swatch['light'][0] }} 50%, {{ $swatch['dark'][0] }} 50%)"></span>
                    <span class="absolute top-2 left-2 h-2.5 w-7 rounded-full" style="background: {{ $swatch['light'][2] }}"></span>
                    <span class="absolute right-2 bottom-2 h-2.5 w-7 rounded-full" style="background: {{ $swatch['dark'][2] }}"></span>
                @else
                    @php [$bg, $card, $accent, $ink] = $swatch[$id]; @endphp
                    <span class="absolute inset-0" style="background: {{ $bg }}"></span>
                    <span class="absolute inset-x-2 top-2 bottom-2 rounded-md" style="background: {{ $card }}; box-shadow: 0 1px 2px rgb(0 0 0 / .15)"></span>
                    <span class="absolute top-3.5 left-3.5 h-1.5 w-8 rounded-full" style="background: {{ $ink }}; opacity: .8"></span>
                    <span class="absolute bottom-3.5 left-3.5 h-2.5 w-6 rounded-full" style="background: {{ $accent }}"></span>
                @endif
            </span>
            <span class="flex items-center gap-1"><i class="{{ ['system' => 'ri-contrast-2-line', 'light' => 'ri-sun-line', 'dark' => 'ri-moon-clear-line', 'night' => 'ri-moon-foggy-line'][$id] }}"></i>{{ $label }}</span>
        </button>
    @endforeach
</div>
@unless ($compact)
    <p class="mt-2 text-xs text-mist" x-data x-text="$store.theme.current.hint + ($store.theme.mode === 'system' ? ' — sekarang ' + ($store.theme.resolved === 'light' ? 'terang' : 'gelap') + '.' : '.')"></p>
@endunless
