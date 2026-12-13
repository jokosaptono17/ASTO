{{-- Tombol tema di bilah atas: ikon tema aktif, klik untuk memilih. --}}
@props(['class' => 'icon-btn', 'align' => 'right'])
<div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
    <button type="button" class="{{ $class }}" @click="open = !open" :aria-expanded="open" aria-haspopup="menu" :title="'Tema: ' + $store.theme.current.label" aria-label="Pilih tema tampilan">
        <i class="text-xl" :class="$store.theme.icon"></i>
    </button>
    <div x-show="open" x-cloak x-transition.origin.top.{{ $align }}
         class="is-themed absolute top-full {{ $align === 'right' ? 'right-0' : 'left-0' }} z-50 mt-2 w-60 rounded-2xl border border-fg/10 bg-ridge p-1.5 shadow-pop" role="menu">
        <p class="px-3 pt-1.5 pb-1 text-[11px] font-semibold text-mist">Tema tampilan</p>
        <template x-for="m in $store.theme.modes" :key="m.id">
            <button type="button" role="menuitemradio" :aria-checked="$store.theme.mode === m.id" @click="$store.theme.set(m.id); open = false"
                    class="flex w-full items-center gap-3 rounded-xl px-3 py-2 text-left text-sm transition hover:bg-fg/[0.06]"
                    :class="$store.theme.mode === m.id ? 'text-neon' : 'text-fog'">
                <i class="text-lg" :class="m.icon"></i>
                <span class="grow leading-tight"><span class="block font-semibold" x-text="m.label"></span><span class="block text-[11px] text-mist" x-text="m.hint"></span></span>
                <i class="ri-check-line text-lg" x-show="$store.theme.mode === m.id"></i>
            </button>
        </template>
    </div>
</div>
