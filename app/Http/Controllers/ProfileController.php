<?php

namespace App\Http\Controllers;

use App\Services\LmsDirectory;
use App\Services\Uniforms\UniformSizes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function show(Request $request, LmsDirectory $lms): View
    {
        $user = $request->user();
        $summary = $lms->summary($user->nrp);

        return view('portal.profile', [
            'user' => $user,
            'visitCount' => $user->visits()->count(),
            'favoriteCount' => $user->favorites()->count(),
            'menteeCount' => $user->mentees()->where('is_active', true)->count(),
            'lms' => ($summary['found'] ?? false) ? $summary : null,
            'uniform' => ['open' => UniformSizes::isOpen(), 'deadline' => UniformSizes::deadline(), 'note' => UniformSizes::note()],
        ]);
    }

    /** Karyawan memperbarui ukuran seragam sendiri (selama admin membuka pembaruan). */
    public function updateSizes(Request $request): RedirectResponse
    {
        if (! UniformSizes::isOpen()) {
            return back()->with('toast', 'Pembaruan ukuran seragam sedang ditutup. Hubungi admin bila ukuran Anda salah.');
        }
        $data = $request->validate([
            'shirt_size' => ['required', Rule::in(UniformSizes::SHIRT)],
            'pants_size' => ['required', 'integer', 'between:'.UniformSizes::PANTS_MIN.','.UniformSizes::PANTS_MAX],
        ], [
            'shirt_size.required' => 'Pilih ukuran baju.',
            'pants_size.required' => 'Pilih ukuran celana.',
            'shirt_size.in' => 'Ukuran baju tidak dikenal.',
            'pants_size.*' => 'Ukuran celana antara '.UniformSizes::PANTS_MIN.' dan '.UniformSizes::PANTS_MAX.' inci.',
        ]);

        $changed = UniformSizes::apply($request->user(), $data['shirt_size'], (int) $data['pants_size'], 'self');

        return redirect()->to(route('profile').'#seragam')
            ->with('toast', $changed ? 'Ukuran seragam disimpan. Terima kasih!' : 'Ukuran seragam sudah sesuai.');
    }

    public function updatePin(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_pin' => ['required', 'digits:6'],
            'pin' => ['required', 'digits:6', 'confirmed', 'different:current_pin'],
        ], [
            'pin.confirmed' => 'Ulangi PIN baru tidak sama.',
            'pin.different' => 'PIN baru harus berbeda dari PIN lama.',
            '*.digits' => 'PIN terdiri dari 6 angka.',
        ]);

        $user = $request->user();
        if (! Hash::check($data['current_pin'], $user->pin)) {
            throw ValidationException::withMessages(['current_pin' => 'PIN lama salah.']);
        }
        $user->forceFill(['pin' => $data['pin']])->save();

        return back()->with('toast', 'PIN berhasil diganti.');
    }
}
