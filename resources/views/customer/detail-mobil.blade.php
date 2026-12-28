@extends('layouts.customer')

@section('title', 'Detail Car')

@section('content')
    @php
        $mobil = $mobil ?? null;
        $fotos = $mobil?->fotos ? $mobil->fotos->sortByDesc('is_utama')->values() : collect();
        $fotoUtama = $mobil?->fotoUtama?->path_foto;
        $dapatDipesan = $dapatDipesan ?? true;
        $labelStatusDetail = $mobil?->status ?? 'Tersedia';
        $jamMulai = $jamMulai ?? '';

        $tanggalMulaiTerpilih = filled($tanggalMulai ?? null) && filled($tanggalSelesai ?? null) && filled($jamMulai);

        if (! $dapatDipesan
            && $labelStatusDetail === \App\Enums\CarStatus::Tersedia->value
            && $tanggalMulaiTerpilih) {
            $labelStatusDetail = \App\Enums\CarStatus::Disewa->value;
        }

        $kelasStatusDetail = match ($labelStatusDetail) {
            'Disewa' => 'bg-primary bg-opacity-10 text-primary',
            'Perbaikan' => 'bg-warning bg-opacity-10 text-warning',
            'Nonaktif' => 'bg-danger bg-opacity-10 text-danger',
            default => 'bg-success bg-opacity-10 text-success',
        };

        $bisaLanjut = $dapatDipesan && $tanggalMulaiTerpilih;
    @endphp

    <nav class="navbar bg-white py-3 border-bottom">
        <div class="container-fluid position-relative d-flex justify-content-center align-items-center px-3">
            <a id="btn-kembali" href="{{ route('customer.katalog', array_filter([
                'tanggal_mulai' => $tanggalMulai ?? null,
                'tanggal_selesai' => $tanggalSelesai ?? null,
                'jam_mulai' => $jamMulai ?: null,
            ])) }}" aria-label="Kembali ke Katalog"
                class="position-absolute start-0 ms-3 d-flex align-items-center justify-content-center rounded-circle bg-light text-decoration-none text-dark fw-bold fs-3 pb-1"
                style="width: 40px; height: 40px; color: #0b1d33;">&lsaquo;</a>
            <h2 class="fs-3 fw-bold m-0" style="color: #0b1d33;">Detail Mobil</h2>
        </div>
    </nav>

    <main>
        @if ($errors->any())
            <div class="alert alert-danger mx-3 mt-3 mb-0 small" role="alert">
                <ul class="mb-0 ps-3">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section class="card border-0 shadow-sm p-3 px-3 rounded-4">
            <div id="carSlider" class="carousel slide mb-2 rounded-4 overflow-hidden shadow-sm position-relative" data-bs-ride="carousel" data-bs-touch="true">
                @if ($fotos->count() > 1)
                    <div class="carousel-indicators mb-2">
                        @foreach ($fotos as $index => $foto)
                            <button type="button" data-bs-target="#carSlider" data-bs-slide-to="{{ $index }}"
                                class="{{ $loop->first ? 'active' : '' }}"
                                @if ($loop->first) aria-current="true" @endif
                                aria-label="Foto {{ $loop->iteration }}"></button>
                        @endforeach
                    </div>
                @endif

                <div class="carousel-inner rounded-4 overflow-hidden bg-light" style="height: 260px;">
                    @forelse ($fotos as $foto)
                        <div class="carousel-item {{ $loop->first ? 'active' : '' }} h-100 position-relative">
                            <img @if ($loop->first) id="img-mobil" @endif
                                src="{{ asset('storage/'.$foto->path_foto) }}"
                                class="d-block w-100 h-100 object-fit-contain"
                                alt="{{ $mobil ? $mobil->nama_mobil : 'Car' }} - Foto {{ $loop->iteration }}">
                            @if ($foto->is_utama)
                                <div class="position-absolute top-0 end-0 m-2">
                                    <span class="badge bg-dark bg-opacity-75 text-white rounded-pill px-3 py-1 small">
                                        ★ Utama
                                    </span>
                                </div>
                            @endif
                        </div>
                    @empty
                        <div class="carousel-item active h-100">
                            <img id="img-mobil"
                                src="{{ $fotoUtama ? asset('storage/'.$fotoUtama) : asset('img/foto-mobil-besar.jpg') }}"
                                class="d-block w-100 h-100 object-fit-contain" alt="Car">
                        </div>
                    @endforelse
                </div>

                @if ($fotos->count() > 1)
                    <button class="carousel-control-prev" type="button" data-bs-target="#carSlider" data-bs-slide="prev" aria-label="Sebelumnya">
                        <span class="carousel-control-prev-icon rounded-circle p-2" aria-hidden="true" style="background-color: rgba(11, 29, 51, 0.45); width: 34px; height: 34px; background-size: 50%;"></span>
                        <span class="visually-hidden">Sebelumnya</span>
                    </button>
                    <button class="carousel-control-next" type="button" data-bs-target="#carSlider" data-bs-slide="next" aria-label="Berikutnya">
                        <span class="carousel-control-next-icon rounded-circle p-2" aria-hidden="true" style="background-color: rgba(11, 29, 51, 0.45); width: 34px; height: 34px; background-size: 50%;"></span>
                        <span class="visually-hidden">Berikutnya</span>
                    </button>
                @endif
            </div>

            @if ($fotos->count() > 1)
                <div class="d-flex align-items-center gap-2 overflow-x-auto pb-2 mb-3">
                    @foreach ($fotos as $index => $foto)
                        <button type="button" data-bs-target="#carSlider" data-bs-slide-to="{{ $index }}"
                            class="btn p-0 border rounded-3 overflow-hidden flex-shrink-0"
                            style="width: 58px; height: 42px; opacity: 0.85;"
                            title="Foto {{ $loop->iteration }}">
                            <img src="{{ asset('storage/'.$foto->path_foto) }}" class="w-100 h-100 object-fit-cover" alt="Thumbnail {{ $loop->iteration }}">
                        </button>
                    @endforeach
                </div>
            @endif

            <div class="card-body p-0">
                <div class="d-flex align-items-center justify-content-between mb-1">
                    <h2 id="nama-mobil" class="card-title fs-4 fw-bold text-dark mb-0">
                        {{ $mobil ? $mobil->merk.' '.$mobil->nama_mobil : '-' }}
                    </h2>
                    <span class="badge {{ $kelasStatusDetail }} px-3 py-2 rounded-pill fw-semibold"
                        title="{{ filled($tanggalMulai ?? null) && filled($tanggalSelesai ?? null) ? 'Status untuk rentang tanggal yang dipilih' : 'Status operasional saat ini, bukan ketersediaan tanggal' }}">
                        {{ $labelStatusDetail }}
                    </span>
                </div>

                <p id="kategori-mobil" class="text-muted small mb-3">
                    {{ $mobil?->jenis ?? '-' }} &middot; {{ $mobil?->transmisi ?? '-' }} {{ $mobil->kapasitas_penumpang ? ', '.$mobil->kapasitas_penumpang.' Kursi' : '' }} {{ ', '.$mobil->jenis_bahan_bakar ?? '-' }} {{ ', '.$mobil->tahun_pembuatan ?? '-' }}
                </p>
                <p id="harga-mobil" class="text-dark fs-5 fw-bold">
                    {{ $mobil ? 'Rp '.number_format($mobil->harga_sewa, 0, ',', '.') : 'Rp -' }} / hari
                </p>
            </div>
        </section>

        <section class="m-0 p-0 min-vh-100 pb-5">
            <h2 class="px-3 mb-3 mt-3 fw-bold h3">Spesifikasi</h2>
            <p class="px-3 mt-1 h6 my-2">
                <span class="fw-bold h6">Kapasitas Penumpang : <span id="spec-kursi"
                        class="text-muted h6">{{ $mobil?->kapasitas_penumpang ?? '-' }}</span></span><br>
                <span class="fw-bold h6">Transmisi : <span id="spec-transmisi"
                        class="text-muted h6">{{ $mobil?->transmisi ?? '-' }}</span></span><br>
                <span class="fw-bold h6">Bahan Bakar : <span id="spec-bbm"
                        class="text-muted h6">{{ $mobil?->jenis_bahan_bakar ?? '-' }}</span></span><br>
                <span class="fw-bold h6">Tahun Pembuatan : <span id="spec-mesin"
                        class="text-muted h6">{{ $mobil?->tahun_pembuatan ?? '-' }}</span></span><br>
                <br><br>
                <span id="deskripsi-mobil" class="h6">{{ $mobil?->deskripsi ?? $mobil?->spesifikasi ?? '-' }}</span>
            </p>
        </section>

        <form id="form-pilih-mobil" action="{{ route('customer.ketersediaan-mobil') }}" method="get"
            @if (! $bisaLanjut) onsubmit="return false;" @endif>
            <input type="hidden" name="id" id="input-id-mobil" value="{{ $mobil?->car_id ?? '' }}">
            <input type="hidden" name="jam-mulai" value="{{ $jamMulai }}">
            @if ($tanggalMulaiTerpilih)
                <input type="hidden" name="tanggal-mulai" value="{{ $tanggalMulai }}">
                <input type="hidden" name="tanggal-selesai" value="{{ $tanggalSelesai }}">
            @endif
            <div class="fixed-bottom bg-white py-3 px-3 border-top shadow-sm">
                <div class="container p-0">
                    <button type="submit" @disabled(! $bisaLanjut)
                        class="btn text-white w-100 py-3 rounded-1 fw-bold d-flex align-items-center justify-content-center gap-2"
                        style="background-color: {{ $bisaLanjut ? '#0b1d33' : '#9aa4b1' }};"> {{ $dapatDipesan ? 'Pilih Mobil' : 'Tidak Tersedia' }}
                        <img src="{{ asset('img/detail mobil/panah-kanan.svg') }}" alt="lanjut" width="18"
                            height="18" />
                    </button>
                    @if (! $tanggalMulaiTerpilih)
                        <p class="text-center text-secondary small mt-2 mb-0">
                            Pilih tanggal di katalog terlebih dahulu.
                            <a href="{{ route('customer.katalog') }}" class="fw-semibold text-decoration-none" style="color: #0b1d33;">Ke katalog</a>
                        </p>
                    @elseif (! $dapatDipesan)
                        <p class="text-center text-danger small mt-2 mb-0">Mobil tidak tersedia untuk tanggal yang dipilih.</p>
                    @endif
                </div>
            </div>
        </form>

        @if (session('modal_tidak_tersedia'))
            @php($modal = session('modal_tidak_tersedia'))
            <div class="modal fade" id="modalTidakTersedia" tabindex="-1" aria-labelledby="modalTidakTersediaLabel"
                aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content rounded-4 border-0">
                        <div class="modal-header border-0 pb-0">
                            <h5 class="modal-title fw-bold" id="modalTidakTersediaLabel">Car Tidak Tersedia</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                        </div>
                        <div class="modal-body pt-2">
                            <p class="text-secondary mb-1">
                                {{ $modal['nama_mobil'] ?? 'Mobil ini' }} tidak tersedia pada tanggal
                                {{ $modal['tanggal_mulai'] ?? '-' }} sampai {{ $modal['tanggal_selesai'] ?? '-' }}.
                            </p>
                            <p class="text-secondary small mb-0">Silakan ganti tanggal sewa atau pilih mobil lain.</p>
                        </div>
                        <div class="modal-footer border-0 pt-0 d-grid gap-2">
                            <a href="{{ route('customer.katalog') }}" class="btn text-white py-3 rounded-pill fw-bold"
                                style="background-color: #0b1d33;">
                                Ganti Tanggal
                            </a>
                            <a href="{{ route('customer.katalog') }}"
                                class="btn btn-outline-dark py-3 rounded-1 fw-bold"
                                style="border-color: #0b1d33; color: #0b1d33;">
                                Ganti Car
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </main>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var modal = document.getElementById('modalTidakTersedia');
            if (modal && typeof bootstrap !== 'undefined') {
                new bootstrap.Modal(modal).show();
            }
        });
    </script>
@endpush
