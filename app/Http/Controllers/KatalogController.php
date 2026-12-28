<?php

namespace App\Http\Controllers;

use App\Models\Car;
use App\Services\Rental\RentangSewa;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/**
 * Menampilkan katalog mobil beserta filter tanggal, merek, jenis, dan harga.
 *
 * Tanpa filter tanggal, katalog memuat mobil Tersedia, Disewa, dan Perbaikan.
 * Bila rentang tanggal diterapkan, query dibatasi ke mobil yang benar-benar
 * dapat dipesan untuk rentang itu (aturan 3.1).
 */
class KatalogController extends Controller
{
    public function __construct(private RentangSewa $rentangSewa) {}

    public function index(Request $request): View
    {
        $keyword = $request->string('keyword')->trim()->toString();
        $merk = $request->string('merk')->trim()->toString();
        $jenis = $request->string('jenis')->trim()->toString();
        $hargaMin = $request->filled('harga_min') ? (int) $request->input('harga_min') : null;
        $hargaMax = $request->filled('harga_max') ? (int) $request->input('harga_max') : null;
        $tanggalMulai = $request->string('tanggal_mulai')->trim()->toString();
        $tanggalSelesai = $request->string('tanggal_selesai')->trim()->toString();
        $jamMulai = $request->string('jam_mulai')->trim()->toString();

        if ($jamMulai === '') {
            $jamMulai = $request->string('jam-mulai')->trim()->toString();
        }

        $rentangTanggal = $this->rentangTanggal($tanggalMulai, $jamMulai, $tanggalSelesai);

        // Filter teks dan harga hanya mempersempit daftar mobil.
        // Filter tanggal juga membatasi hasil ke mobil yang dapat dipesan pada rentang itu.
        $carsQuery = Car::query()->tampilDiKatalog();

        if ($rentangTanggal !== null) {
            $carsQuery->tersediaUntuk($rentangTanggal['start'], $rentangTanggal['end']);
        }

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
            'tanggalMulai' => $rentangTanggal !== null ? $tanggalMulai : '',
            'tanggalSelesai' => $rentangTanggal !== null ? $tanggalSelesai : '',
            'jamMulai' => $rentangTanggal !== null ? $jamMulai : '',
            'labelTanggalMulai' => $rentangTanggal !== null
                ? $rentangTanggal['start']->format('d M Y H:i')
                : '',
            'labelTanggalSelesai' => $rentangTanggal !== null
                ? $rentangTanggal['end']->format('d M Y H:i')
                : '',
            'labelRentangTanggal' => $rentangTanggal !== null
                ? $rentangTanggal['start']->format('d M Y H:i')
                    .' – '.$rentangTanggal['end']->format('d M Y H:i')
                : '',
            'isFilterAktif' => $keyword !== ''
                || $merk !== ''
                || $jenis !== ''
                || $hargaMin !== null
                || $hargaMax !== null
                || $jamMulai !== ''
                || $rentangTanggal !== null,
        ]);
    }

    /**
     * Mengubah input tanggal dan jam mulai menjadi rentang sewa.
     *
     * Mengembalikan null bila filter tidak lengkap/tidak valid, sehingga filter
     * tanggal dianggap tidak aktif (bukan menampilkan halaman error).
     *
     * @return array{start: Carbon, end: Carbon, duration: int}|null
     */
    private function rentangTanggal(string $mulai, string $jamMulai, string $selesai): ?array
    {
        if ($mulai === '' || $jamMulai === '' || $selesai === '') {
            return null;
        }

        if (preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $jamMulai) !== 1) {
            return null;
        }

        try {
            $rentang = $this->rentangSewa->hitung($mulai, $jamMulai, $selesai);
        } catch (Throwable) {
            return null;
        }

        // Waktu mulai masa lalu atau rentang terbalik diabaikan.
        if ($rentang['start']->isBefore(now())) {
            return null;
        }

        return $rentang;
    }
}
