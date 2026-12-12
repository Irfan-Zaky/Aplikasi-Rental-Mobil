<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Models\Rental;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/**
 * Menampilkan katalog mobil beserta filter tanggal, merek, jenis, dan harga.
 *
 * Catatan penting: mobil yang sudah terbooking TIDAK dihapus dari hasil query.
 * Controller hanya mengirim daftar `carIdsTerboking`; Blade yang memberi badge
 * "Disewa" dan menonaktifkan tombol pilih untuk mobil tersebut.
 */
class KatalogController extends Controller
{
    public function index(Request $request): View
    {
        $keyword = $request->string('keyword')->trim()->toString();
        $merk = $request->string('merk')->trim()->toString();
        $jenis = $request->string('jenis')->trim()->toString();
        $hargaMin = $request->filled('harga_min') ? (int) $request->input('harga_min') : null;
        $hargaMax = $request->filled('harga_max') ? (int) $request->input('harga_max') : null;
        $rentangTanggal = $this->rentangTanggal(
            $request->string('tanggal_mulai')->trim()->toString(),
            $request->string('tanggal_selesai')->trim()->toString(),
        );

        // Filter teks dan harga hanya mempersempit daftar mobil.
        // Filter tanggal TIDAK menghapus mobil; hasilnya dipakai untuk badge di view.
        $carsQuery = Car::query()->tampilDiKatalog();

        $cars = $carsQuery
            ->with('fotoUtama')
            ->when($keyword !== '', function (Builder $query) use ($keyword): void {
                $query->where(function (Builder $query) use ($keyword): void {
                    $query->where('nama_mobil', 'like', "%{$keyword}%")
                        ->orWhere('merk', 'like', "%{$keyword}%")
                        ->orWhere('spesifikasi', 'like', "%{$keyword}%");
                });
            })
            ->when($merk !== '', function (Builder $query) use ($merk): void {
                $query->where(function (Builder $query) use ($merk): void {
                    $query->where('merk', $merk)
                        ->orWhere('merk', 'like', "%{$merk}%");
                });
            })
            ->when($jenis !== '', fn (Builder $q) => $q->where('jenis', $jenis))
            ->when($request->filled('status'), fn (Builder $q) => $q->where('status', $request->string('status')->toString()))
            ->when($hargaMin !== null, fn (Builder $q) => $q->where('harga_sewa', '>=', $hargaMin))
            ->when($hargaMax !== null, fn (Builder $q) => $q->where('harga_sewa', '<=', $hargaMax))
            ->latest()
            ->get();

        // Hanya mencari ID mobil yang tanggalnya bentrok, bukan membuang baris mobilnya.
        // Dengan begitu card tetap tampil dan bisa diberi keterangan "Disewa".
        $carIdsTerboking = $rentangTanggal !== null
            ? $this->carIdsTerboking($cars->pluck('car_id')->all(), $rentangTanggal[0], $rentangTanggal[1])
            : [];

        // Daftar merek dan jenis untuk mengisi dropdown filter.
        $daftarMerk = Car::query()
            ->tampilDiKatalog()
            ->whereNotNull('merk')
            ->where('merk', '!=', '')
            ->distinct()
            ->orderBy('merk')
            ->pluck('merk');

        $daftarJenis = collect(['MPV', 'SUV', 'Hatchback', 'Sedan'])
            ->merge(
                Car::query()
                    ->tampilDiKatalog()
                    ->whereNotNull('jenis')
                    ->where('jenis', '!=', '')
                    ->distinct()
                    ->pluck('jenis')
            )
            ->filter()
            ->unique()
            ->values();

        return view('customer.katalog', [
            'cars' => $cars,
            'jumlahCar' => $cars->count(),
            'daftarMerk' => $daftarMerk,
            'daftarJenis' => $daftarJenis,
            'keyword' => $keyword,
            'selectedMerk' => $merk,
            'selectedJenis' => $jenis,
            'hargaMin' => $hargaMin,
            'hargaMax' => $hargaMax,
            'carIdsTerboking' => $carIdsTerboking,
            'tanggalMulai' => $rentangTanggal !== null ? $rentangTanggal[0]->toDateString() : '',
            'tanggalSelesai' => $rentangTanggal !== null ? $rentangTanggal[1]->toDateString() : '',
            'labelRentangTanggal' => $rentangTanggal !== null
                ? $rentangTanggal[0]->translatedFormat('d M Y').' – '.$rentangTanggal[1]->translatedFormat('d M Y')
                : '',
            'isFilterAktif' => $keyword !== ''
                || $merk !== ''
                || $jenis !== ''
                || $hargaMin !== null
                || $hargaMax !== null
                || $rentangTanggal !== null,
        ]);
    }

    /**
     * Mengembalikan ID mobil yang punya rental pemblokir pada rentang tanggal.
     *
     * Rental dianggap memblokir bila statusnya Menunggu Verifikasi, Pembayaran
     * Berhasil, Berjalan, Terlambat, atau Menunggu Pembayaran yang belum kedaluwarsa.
     *
     * @param  list<int>  $carIds
     * @return list<int>
     */
    private function carIdsTerboking(array $carIds, Carbon $mulai, Carbon $selesai): array
    {
        if ($carIds === []) {
            return [];
        }

        return Rental::query()
            ->whereIn('car_id', $carIds)
            ->beririsan($mulai, $selesai)
            ->pemblokir()
            ->pluck('car_id')
            ->map(static fn ($carId): int => (int) $carId)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Mengubah dua string tanggal menjadi pasangan Carbon [mulai, selesai].
     *
     * Mengembalikan null bila filter tidak lengkap/tidak valid, sehingga filter
     * tanggal dianggap tidak aktif (bukan menampilkan halaman error).
     *
     * @return array{0: Carbon, 1: Carbon}|null
     */
    private function rentangTanggal(string $mulai, string $selesai): ?array
    {
        if ($mulai === '' || $selesai === '') {
            return null;
        }

        try {
            // Tanda "!" mereset waktu ke 00:00:00 agar parser tidak memakai jam sekarang.
            $start = Carbon::createFromFormat('!Y-m-d', $mulai)->startOfDay();
            $end = Carbon::createFromFormat('!Y-m-d', $selesai)->endOfDay();
        } catch (Throwable) {
            return null;
        }

        // Tanggal masa lalu atau rentang terbalik diabaikan.
        if ($start->isBefore(today()) || $end->lessThan($start)) {
            return null;
        }

        return [$start, $end];
    }
}
