<?php

namespace App\Services\Uniforms;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Spreadsheet;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Impor ukuran seragam dari Excel "Data Seragam" (mis. Seragam 2027.xlsx dari SharePoint).
 * Kolom dikenali dari judulnya (NRP, UKURAN BAJU, UKURAN CELANA); bila judul tidak ketemu,
 * dipakai posisi baku file tersebut: B = NRP, H = baju, I = celana.
 * Dua langkah: parse() → pratinjau (plan) → apply(). File tidak disimpan di server.
 */
class UniformImporter
{
    /** @return list<array{nrp:string,name:?string,shirt_raw:string,pants_raw:string,shirt:?string,pants:?int}> */
    public function parse(string $path, string $extension): array
    {
        $rows = Spreadsheet::read($path, $extension, 'Data Seragam');
        [$headerAt, $col] = $this->columns($rows);

        $out = [];
        foreach (array_slice($rows, $headerAt + 1) as $row) {
            $nrp = User::normalizeNrp($row[$col['nrp']] ?? '');
            if ($nrp === '' || ! preg_match('/^[A-Z]{0,3}\d{4,}$/', $nrp)) {
                continue; // baris kosong / judul berulang / catatan
            }
            $shirtRaw = trim((string) ($row[$col['shirt']] ?? ''));
            $pantsRaw = trim((string) ($row[$col['pants']] ?? ''));
            $out[] = [
                'nrp' => $nrp,
                'name' => $col['name'] !== null ? (trim((string) ($row[$col['name']] ?? '')) ?: null) : null,
                'shirt_raw' => $shirtRaw, 'pants_raw' => $pantsRaw,
                'shirt' => UniformSizes::shirt($shirtRaw), 'pants' => UniformSizes::pantsSize($pantsRaw),
            ];
        }
        if (! $out) {
            throw new RuntimeException('Tidak ada baris NRP yang terbaca. Pastikan file berisi sheet "Data Seragam" dengan kolom NRP, UKURAN BAJU, dan UKURAN CELANA.');
        }

        return $out;
    }

    /**
     * Bandingkan isi file dengan data AstoOne.
     *
     * @param  bool  $keepSelf  jangan timpa ukuran yang sudah diperbarui sendiri oleh karyawan
     */
    public function plan(array $entries, bool $keepSelf = true): array
    {
        // NRP ganda di file: baris terakhir yang dipakai
        $byNrp = collect($entries)->keyBy('nrp');
        $duplicates = count($entries) - $byNrp->count();
        $users = User::whereIn('nrp', $byNrp->keys())->get()->keyBy('nrp');

        $groups = ['change' => [], 'same' => [], 'protected' => [], 'invalid' => [], 'missing' => []];
        $partial = 0;
        foreach ($byNrp as $nrp => $e) {
            $u = $users->get($nrp);
            if (! $u) {
                $groups['missing'][] = $e;

                continue;
            }
            if ($e['shirt'] === null && $e['pants'] === null) {
                $groups['invalid'][] = $e + ['user' => $u];

                continue;
            }
            // Nilai yang tidak sah di file tidak menghapus nilai lama
            $shirt = $e['shirt'] ?? $u->shirt_size;
            $pants = $e['pants'] ?? $u->pants_size;
            $row = $e + ['user' => $u, 'new_shirt' => $shirt, 'new_pants' => $pants, 'partial' => $e['shirt'] === null || $e['pants'] === null];
            if ($shirt === $u->shirt_size && $pants === $u->pants_size) {
                $groups['same'][] = $row;
            } elseif ($keepSelf && $u->sizes_source === 'self') {
                $groups['protected'][] = $row;
            } else {
                $groups['change'][] = $row;
                $partial += $row['partial'] ? 1 : 0;
            }
        }
        $notInFile = User::where('is_active', true)->whereNotIn('nrp', $byNrp->keys())->count();

        return $groups + ['total' => count($entries), 'duplicates' => $duplicates, 'partial' => $partial, 'not_in_file' => $notInFile];
    }

    /** Terapkan baris "change" dari plan. Mengembalikan jumlah yang diperbarui. */
    public function apply(array $plan, ?string $fileName = null): int
    {
        $n = 0;
        foreach ($plan['change'] as $row) {
            $n += UniformSizes::apply($row['user'], $row['new_shirt'], $row['new_pants'], 'import', log: false) ? 1 : 0;
        }
        if ($n) {
            ActivityLog::record('uniform.import', "Impor ukuran seragam{$this->from($fileName)}: {$n} karyawan diperbarui");
        }

        return $n;
    }

    private function from(?string $fileName): string
    {
        return $fileName ? ' dari '.mb_substr($fileName, 0, 80) : '';
    }

    /**
     * Cari baris judul (10 baris pertama) & posisi kolom.
     *
     * @return array{0:int,1:array{nrp:int,shirt:int,pants:int,name:?int}}
     */
    private function columns(array $rows): array
    {
        foreach (array_slice($rows, 0, 10, true) as $i => $row) {
            $find = function (callable $match) use ($row): ?int {
                foreach ($row as $c => $v) {
                    if ($match(mb_strtoupper(trim((string) $v)))) {
                        return $c;
                    }
                }

                return null;
            };
            $nrp = $find(fn ($v) => $v === 'NRP' || str_starts_with($v, 'NRP '));
            // Utamakan judul "UKURAN …" agar kolom jumlah seperti "KEMEJA LAPANGAN" tidak ikut terambil
            $shirt = $find(fn ($v) => str_contains($v, 'UKURAN') && (str_contains($v, 'BAJU') || str_contains($v, 'KEMEJA')))
                ?? $find(fn ($v) => str_contains($v, 'BAJU'));
            $pants = $find(fn ($v) => str_contains($v, 'UKURAN') && str_contains($v, 'CELANA'))
                ?? $find(fn ($v) => str_contains($v, 'CELANA'));
            if ($nrp !== null && ($shirt !== null || $pants !== null)) {
                return [$i, ['nrp' => $nrp, 'shirt' => $shirt ?? 7, 'pants' => $pants ?? 8, 'name' => $find(fn ($v) => $v === 'NAMA' || str_starts_with($v, 'NAMA '))]];
            }
        }
        // Tanpa judul yang dikenali: posisi baku file Data Seragam (B, H, I)
        if (! $rows) {
            throw new RuntimeException('File kosong.');
        }

        return [-1, ['nrp' => 1, 'shirt' => 7, 'pants' => 8, 'name' => 2]];
    }
}
