@extends('layouts.admin', ['active' => 'transaksi'])

@section('title', 'Detail Pesanan / Transaksi')

@section('content')
    @include('components.admin-header', [
        'kicker' => 'TINDAKAN TRANSAKSI',
        'judul' => 'Detail Pesanan / Transaksi',
        'deskripsi' => 'Tinjau identitas, jadwal sewa, pembayaran, dan dokumen verifikasi sebelum memproses pesanan',
    ])

    <main>
        @if (session('success'))
            <div class="alert alert-success alert-dismissible fade show rounded-4 shadow-sm" role="alert">
                {{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
            </div>
        @endif

        <section>
            <div class="container py-4">
                <div class="row g-4 align-items-start">
                    <div class="col-12 col-lg-6">
                        <div class="card border-0 shadow-sm rounded-4 p-4 bg-white h-100">
                            <div class="card-data-customer">
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <h5 class="fw-bold text-dark m-0">Data Customer & Pesanan</h5>
                                    <span class="gap-1">
                                        <strong class="text-white rounded-circle d-inline-flex justify-content-center align-items-center" style="width: 28px; height: 28px; background-color: #ff7a3d; font-size: 11px;">{{ $transaksi->inisial ?? 'NP' }}</strong> Pelanggan terverifikasi
                                    </span>
                                </div>

                                <ul class="list-unstyled mb-4">
                                    <li class="d-flex justify-content-between align-items-center py-2 border-bottom border-light">
                                        <span class="text-muted small">Nama customer</span>
                                        <strong class="text-dark small">{{ $transaksi->nama_customer ?? 'Nadia Putri' }}</strong>
                                    </li>
                                    <li class="d-flex justify-content-between align-items-center py-2 border-bottom border-light">
                                        <span class="text-muted small">Nomor HP</span>
                                        <strong class="text-dark small">{{ $transaksi->no_hp ?? '0812 8840 2196' }}</strong>
                                    </li>
                                    <li class="d-flex justify-content-between align-items-center py-2 border-bottom border-light">
                                        <span class="text-muted small">Car</span>
                                        <strong class="text-dark small">{{ $transaksi->nama_mobil ?? 'Toyota Avanza 1.5 G' }}</strong>
                                    </li>
                                    <li class="d-flex justify-content-between align-items-center py-2 border-bottom border-light">
                                        <span class="text-muted small">Tanggal sewa</span>
                                        <strong class="text-dark small">{{ $transaksi->tgl_sewa ?? '12-14 Oktober 2026' }}</strong>
                                    </li>
                                    <li class="d-flex justify-content-between align-items-center py-2 border-bottom border-light">
                                        <span class="text-muted small">Durasi</span>
                                        <strong class="text-dark small">{{ $transaksi->durasi ?? '4 hari' }}</strong>
                                    </li>
                                    <li class="d-flex justify-content-between align-items-center py-2 border-bottom border-light">
                                        <span class="text-muted small">Layanan</span>
                                        <strong class="text-dark small">{{ $transaksi->layanan ?? 'Lepas Kunci' }}</strong>
                                    </li>
                                    <li class="d-flex justify-content-between align-items-center py-2 border-bottom border-light">
                                        <span class="text-muted small">Penerimaan</span>
                                        <strong class="text-dark small">{{ $transaksi->penerimaan ?? 'Diantar · 08.00 WIB' }}</strong>
                                    </li>
                                    <li class="d-flex justify-content-between align-items-center py-2">
                                        <span class="text-muted small">Status pesanan</span>
                                        <span class="badge bg-warning-subtle text-warning border border-warning-subtle px-3 py-1 rounded-pill small fw-medium">{{ $transaksi->status ?? 'Menunggu Verifikasi' }}</span>
                                    </li>
                                </ul>

                                <div class="bg-light p-3 rounded-4 d-flex justify-content-between align-items-center mt-auto border">
                                    <span class="text-muted small fw-medium">Kode Booking</span>
                                    <span class="badge bg-warning-subtle text-warning border border-warning-subtle px-3 py-1 rounded-pill fw-bold">{{ $transaksi->kode_booking ?: '-' }}</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-12 col-lg-6">
                        <div class="card border-0 shadow-sm rounded-4 p-4 bg-white h-100">
                            <h5 class="fw-bold text-dark mb-3">Pembayaran</h5>

                            <ul class="list-unstyled mb-0">
                                <li class="d-flex justify-content-between align-items-center py-2 border-bottom border-light">
                                    <span class="text-muted small">Metode</span>
                                    <strong class="text-dark small">{{ $transaksi->metode_pembayaran ?? 'Tunai' }}</strong>
                                </li>
                                <li class="d-flex justify-content-between align-items-center py-2 border-bottom border-light">
                                    <span class="text-muted small">Kode pembayaran</span>
                                    <strong class="text-dark small">{{ $transaksi->kode_pembayaran ?: '-' }}</strong>
                                </li>
                                <li class="d-flex justify-content-between align-items-center py-2 border-bottom border-light">
                                    <span class="text-muted small">Harga/hari</span>
                                    <strong class="text-dark small">{{ $transaksi->harga_per_hari ?? 'Rp 350.000' }}</strong>
                                </li>
                                <li class="d-flex justify-content-between align-items-center py-2 border-bottom border-light">
                                    <span class="text-muted small">Durasi</span>
                                    <strong class="text-dark small">{{ $transaksi->durasi_pembayaran ?? '3 hari' }}</strong>
                                </li>
                                <li class="d-flex justify-content-between align-items-center py-2 border-bottom border-light">
                                    <span class="text-muted small">Subtotal</span>
                                    <strong class="text-dark small">{{ $transaksi->subtotal ?? 'Rp 1.575.000' }}</strong>
                                </li>
                                <li class="d-flex justify-content-between align-items-center py-2 border-bottom border-light">
                                    <span class="text-muted small">Biaya antar</span>
                                    <strong class="text-dark small">{{ $transaksi->biaya_antar ?? 'Rp 75.000' }}</strong>
                                </li>
                                <li class="d-flex justify-content-between align-items-center py-2 border-bottom border-light">
                                    <span class="text-muted small">Total pembayaran</span>
                                    <strong class="text-dark small">{{ $transaksi->total_biaya ?? 'Rp 1.650.000' }}</strong>
                                </li>
                                <li class="d-flex justify-content-between align-items-center pt-3">
                                    <span class="text-muted small">Status pembayaran</span>
                                    <span class="badge bg-warning-subtle text-warning border border-warning-subtle px-3 py-1 rounded-pill small fw-medium">{{ $transaksi->status_pembayaran ?? 'Menunggu' }}</span>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <div class="col-12">
            <div class="card border-0 shadow-sm rounded-4 p-4 bg-white h-100 mb-3">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <h2 class="fw-bold text-dark mb-1">Dokumen Verifikasi</h2>
                        <p class="text-muted mb-0">Pastikan nama dan wajah sesuai sebelum mengonfirmasi pembayaran.</p>
                    </div>
                    <div>
                        <span class="text-success d-inline-flex align-items-center gap-1 fw-bold">
                            <img src="{{ asset('img_admin/detail-transaksi/shield-check.svg') }}" alt="" />
                            {{ collect([$rental->customer_ktp_photo, $rental->customer_sim_photo, $rental->customer_selfie_photo])->filter()->count() }} dokumen diterima
                        </span>
                    </div>
                </div>
                <div class="document-images-container d-flex align-items-center flex-wrap mb-3 gap-3">
                    <div class="doc-box">
                        <img src="{{ route('admin.transaksi.dokumen', ['rental' => $rental, 'jenis' => 'ktp']) }}" alt="Foto KTP" />
                    </div>
                    @if (filled($rental->customer_sim_photo))
                        <div class="doc-box">
                            <img src="{{ route('admin.transaksi.dokumen', ['rental' => $rental, 'jenis' => 'sim']) }}" alt="Foto SIM" />
                        </div>
                    @endif
                    <div class="doc-box">
                        <img src="{{ route('admin.transaksi.dokumen', ['rental' => $rental, 'jenis' => 'selfie']) }}" alt="Foto Selfie KTP" />
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex align-items-center gap-3 flex-wrap">
            @if ($bisaDikonfirmasi)
                <form action="{{ route('admin.transaksi.konfirmasi-pembayaran', $rental) }}" method="POST" class="form-konfirmasi" data-pesan="Konfirmasi pembayaran ini?">
                    @csrf
                    <button type="submit" class="btn text-white px-4 py-2 rounded-3 fw-medium d-inline-flex align-items-center gap-2 shadow-sm" style="background-color: #ff7a3d;">
                        <img src="{{ asset('img_admin/detail-transaksi/badge-check.svg') }}" alt="" width="20" height="20" />
                        <span>Konfirmasi Pembayaran</span>
                    </button>
                </form>
            @endif

            @if ($bisaSerahTerima)
                <form action="{{ route('admin.transaksi.serah-terima', $rental) }}" method="POST" class="form-konfirmasi" data-pesan="Catat serah terima unit untuk transaksi ini?">
                    @csrf
                    <button type="submit" class="btn text-white px-4 py-2 rounded-3 fw-medium d-inline-flex align-items-center gap-2 shadow-sm" style="background-color: #0d1b2a;" title="Serah terima kendaraan kepada customer">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.5 2.8C2.1 11 2 11.5 2 12v4c0 .6.4 1 1 1h2"/>
                            <circle cx="7" cy="17" r="2"/>
                            <path d="M9 17h6"/>
                            <circle cx="17" cy="17" r="2"/>
                        </svg>
                        <span>Serah Terima Unit</span>
                    </button>
                </form>
            @endif

            @if ($bisaDiselesaikan)
                @if ($terlambat)
                    <button type="button" class="btn text-dark px-4 py-2 rounded-3 fw-medium d-inline-flex align-items-center gap-2 shadow-sm bg-white" style="border-color: #cbd5e1;" data-bs-toggle="modal" data-bs-target="#modalDenda">
                        <img src="{{ asset('img_admin/detail-transaksi/check-circle.svg') }}" alt="" width="20" height="20" />
                        <span>Selesaikan Transaksi</span>
                    </button>
                @else
                    <form action="{{ route('admin.transaksi.selesaikan', $rental) }}" method="POST" class="form-konfirmasi" data-pesan="Selesaikan transaksi ini?">
                        @csrf
                        <button type="submit" class="btn text-dark px-4 py-2 rounded-3 fw-medium d-inline-flex align-items-center gap-2 shadow-sm bg-white" style="border-color: #cbd5e1;">
                            <img src="{{ asset('img_admin/detail-transaksi/check-circle.svg') }}" alt="" width="20" height="20" />
                            <span>Selesaikan Transaksi</span>
                        </button>
                    </form>
                @endif
            @endif

            @if ($bisaDibatalkan)
                <form action="{{ route('admin.transaksi.batalkan', $rental) }}" method="POST" class="form-konfirmasi d-flex align-items-center gap-2" data-pesan="Batalkan pesanan ini?">
                    @csrf
                    <input type="text" name="cancel_reason" class="form-control form-control-sm" style="width: 220px;" placeholder="Alasan pembatalan" maxlength="255" required>
                    <button type="submit" class="btn text-danger px-4 py-2 rounded-3 fw-medium shadow-sm" style="color: #dc2626; background-color: #fef2f2; border: 1px solid #fca5a5;">
                        <span>Batalkan Pesanan</span>
                    </button>
                </form>
            @endif

            <a href="{{ route('admin.transaksi') }}" class="btn btn-outline-light px-4 py-2 rounded-3 fw-medium shadow-sm bg-white text-decoration-none" style="border-color: #ff7a00; color:#ff7a00">Kembali</a>
        </div>

        <section aria-label="Riwayat Status" class="mt-4">
            <div class="card border-0 shadow-sm rounded-4 p-4 bg-white">
                <h4 class="fw-bold mb-4">Riwayat Status</h4>
                <div class="row g-3">
                    @forelse ($rental->bookingHistories->sortBy('sequence_no') as $history)
                        <div class="col-12 col-md-6 col-xl-3">
                            <div class="card border border-secondary-subtle shadow-sm rounded-3 p-3 h-100 bg-white">
                                <div class="d-flex align-items-center gap-2 mb-2">
                                    <img src="{{ asset('img_admin/detail-riwayat-transaksi/check.svg') }}" alt="" width="20" />
                                    <h6 class="fw-bold mb-0" style="font-size: 14px;">
                                        {{ $history->sequence_no }}. {{ $history->status->value }}
                                    </h6>
                                </div>
                                <div>
                                    <p class="text-primary small mb-1 fw-semibold" style="font-size: 12px;">
                                        {{ $history->changedAtWib()?->format('d M Y · H.i') }} WIB
                                    </p>
                                    <small class="text-muted" style="font-size: 11px;">{{ $history->note ?: 'Perubahan status' }}</small>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="col-12 text-muted small">Belum ada riwayat status.</div>
                    @endforelse
                </div>
            </div>
        </section>
    </main>

    @if ($bisaDiselesaikan && $terlambat)
        <div class="modal fade" id="modalDenda" tabindex="-1" aria-labelledby="modalDendaLabel" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold" id="modalDendaLabel">Pengembalian Terlambat</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted small mb-3">
                            Keterlambatan {{ $lamaTerlambat }}.
                            nominal denda per jam: Rp {{ number_format($nominalDenda, 0, ',', '.') }}.
                            Denda dihitung otomatis oleh sistem.
                        </p>
                        <div class="alert alert-warning fw-bold mb-0">
                            Rp {{ number_format($dendaOtomatis, 0, ',', '.') }}
                        </div>
                    </div>
                    <div class="modal-footer flex-column gap-2">
                        <form action="{{ route('admin.transaksi.selesaikan', $rental) }}" method="POST" class="form-konfirmasi w-100" data-pesan="Konfirmasi pengembalian terlambat ini?">
                            @csrf
                            <input type="hidden" name="konfirmasi" value="1">
                            <button type="submit" class="btn text-white w-100" style="background-color: #ff7a3d;">Konfirmasi & Selesaikan</button>
                        </form>
                        <form action="{{ route('admin.transaksi.selesaikan', $rental) }}" method="POST" class="form-konfirmasi w-100" data-pesan="Selesaikan tanpa denda? Pastikan customer benar-benar mengembalikan mobil tepat waktu.">
                            @csrf
                            <input type="hidden" name="tanpa_denda" value="1">
                            <button type="submit" class="btn btn-outline-secondary w-100">Selesaikan Tanpa Denda</button>
                        </form>
                        <button type="button" class="btn btn-link text-decoration-none" data-bs-dismiss="modal">Batal</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
@endsection

@push('styles')
    <style>
        .doc-box { flex: 0 0 240px; max-width: 240px; }
        .doc-box img { width: 100%; height: 160px; object-fit: cover; border-radius: 12px; box-shadow: 0 2px 8px rgba(11, 29, 51, 0.12); }
    </style>
@endpush


