<?php

namespace App\Services\Uniforms;

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Aturan ukuran seragam: daftar ukuran sah, penyeragaman penulisan, jendela pembaruan
 * oleh karyawan, dan satu pintu untuk menyimpan (dicatat di log aktivitas).
 */
class UniformSizes
{
    /** Urutan baku dari kecil ke besar. */
    public const SHIRT = ['XS', 'S', 'M', 'L', 'XL', '2XL', '3XL', '4XL', '5XL'];

    /** Lingkar pinggang (inci). */
    public const PANTS_MIN = 26;

    public const PANTS_MAX = 50;

    public const SOURCES = ['self' => 'diperbarui sendiri', 'admin' => 'diisi admin', 'import' => 'impor data seragam'];

    /** @return int[] */
    public static function pants(): array
    {
        return range(self::PANTS_MIN, self::PANTS_MAX);
    }

    /** "xxl" → "2XL", " l " → "L", "Xl" → "XL". Nilai tak dikenal → null. */
    public static function shirt(mixed $value): ?string
    {
        $v = Str::upper(preg_replace('/\s+/', '', (string) $value));
        $v = match ($v) {
            'XXL' => '2XL', 'XXXL' => '3XL', 'XXXXL' => '4XL', 'XXXXXL' => '5XL',
            'XXS', 'EXTRASMALL' => 'XS', 'SMALL' => 'S', 'MEDIUM' => 'M', 'LARGE' => 'L',
            default => $v,
        };

        return in_array($v, self::SHIRT, true) ? $v : null;
    }

    /** "32", "32.0", " 32 inch" → 32. Di luar 26–50 (mis. 0, #N/A) → null. */
    public static function pantsSize(mixed $value): ?int
    {
        if (! preg_match('/^\s*(\d{2})(?:[.,]0+)?\s*(?:in(?:ch|ci)?|")?\s*$/i', (string) $value, $m)) {
            return null;
        }
        $n = (int) $m[1];

        return $n >= self::PANTS_MIN && $n <= self::PANTS_MAX ? $n : null;
    }

    /** Karyawan boleh memperbarui sendiri? (diatur admin: buka/tutup + batas tanggal opsional) */
    public static function isOpen(): bool
    {
        if (Setting::get('uniform_open', '1') !== '1') {
            return false;
        }
        $deadline = self::deadline();

        return ! $deadline || now()->lte($deadline);
    }

    public static function deadline(): ?Carbon
    {
        $d = Setting::get('uniform_deadline');

        return $d ? Carbon::parse($d)->endOfDay() : null;
    }

    public static function note(): ?string
    {
        return Setting::get('uniform_note') ?: null;
    }

    /**
     * Simpan ukuran. Mengembalikan true bila ada yang berubah.
     *
     * @param  'self'|'admin'|'import'  $source
     */
    public static function apply(User $user, ?string $shirt, ?int $pants, string $source, bool $log = true): bool
    {
        $before = [$user->shirt_size, $user->pants_size];
        if ($before === [$shirt, $pants]) {
            return false;
        }
        $user->forceFill(['shirt_size' => $shirt, 'pants_size' => $pants, 'sizes_updated_at' => now(), 'sizes_source' => $source])->save();
        if ($log) {
            $who = $source === 'self' ? 'Memperbarui ukuran seragam sendiri' : "Mengubah ukuran seragam {$user->nrp}";
            ActivityLog::record('uniform.'.$source, "{$who}: baju ".($before[0] ?? '–').' → '.($shirt ?? '–').', celana '.($before[1] ?? '–').' → '.($pants ?? '–'));
        }

        return true;
    }

    /** Label singkat, mis. "L · 32". */
    public static function label(User $user): ?string
    {
        if (! $user->shirt_size && ! $user->pants_size) {
            return null;
        }

        return ($user->shirt_size ?? '–').' · '.($user->pants_size ?? '–');
    }
}
