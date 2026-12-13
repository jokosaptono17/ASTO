{{-- Pengingat di beranda: ukuran seragam belum lengkap & admin sedang membuka pembaruan --}}
@if (! $user->hasUniformSizes() && \App\Services\Uniforms\UniformSizes::isOpen())
    @php $deadline = \App\Services\Uniforms\UniformSizes::deadline(); @endphp
    <a href="{{ route('profile', ['seragam' => 1]) }}#seragam" class="mx-4 mt-4 flex items-center gap-3 rounded-2xl border border-fg/[0.08] bg-bench p-3.5 pr-4 transition hover:border-neon/40 lg:mx-0 lg:mt-4">
        <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-neon/10 text-neon"><i class="ri-shirt-line text-2xl"></i></span>
        <span class="min-w-0 grow leading-tight">
            <span class="block font-semibold">Lengkapi ukuran seragam</span>
            <span class="block truncate text-sm text-mist">{{ $deadline ? 'Paling lambat '.$deadline->locale('id')->translatedFormat('j M Y') : 'Ukuran baju & celana untuk pengadaan seragam' }}</span>
        </span>
        <span class="inline-flex items-center gap-1 text-sm font-semibold text-neon">Isi <i class="ri-arrow-right-s-line text-lg"></i></span>
    </a>
@endif
