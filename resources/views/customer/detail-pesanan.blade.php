@extends('layouts.customer')

@section('title', 'Detail Pesanan')

@section('content')
    @php
        $pesanan = $pesanan ?? null;
        $tahap = (int) data_get($pesanan, 'tahap', 1);
        $ikonBiru = asset('img/detail pesanan/bulat-biru.svg');
        $ikonPutih = asset('img/detail pesanan/bulat-putih.svg');
        $fraksiProgres = ($tahap - 1) / 2;
    @endphp

    <nav class="navbar bg-white py-3 border-bottom">
        <div class="container-fluid position-relative d-flex justify-content-center align-items-center px-3">
            <a href="{{ url('/customer/riwayat') }}" aria-label="Kembali ke Riwayat"
                class="position-absolute start-0 ms-3 d-flex align-items-center justify-content-center rounded-circle bg-light text-decoration-none text-dark fw-bold fs-3 pb-1"
                style="width: 40px; height: 40px; color: #0b1d33;">&lsaquo;</a>
            <h2 class="fs-3 fw-bold m-0" style="color: #0b1d33;">Detail Pesanan</h2>
        </div>
    </nav>

    <main>
        <section aria-label="Tahapan pesanan" class="px-4 py-3 bg-white rounded-4 shadow-sm my-3">
            @if (data_get($pesanan, 'dibatalkan'))
                <div class="d-flex align-items-start gap-3" role="status">
                    <span aria-hidden="true"
                        class="d-inline-flex align-items-center justify-content-center rounded-circle flex-shrink-0 fw-bold"
                        style="width: 36px; height: 36px; background-color: #fef2f2; color: #dc2626;">!</span>
                    <div>
                        <h6 class="fw-bold mb-1" style="color: #dc2626;">Pesanan Dibatalkan</h6>
                        <p class="text-muted small mb-1">
                            {{ data_get($pesanan, 'cancel_reason') ?: 'Pesanan ini telah dibatalkan oleh admin.' }}
                        </p>
                        @if (data_get($pesanan, 'cancelled_at'))
                            <p class="text-muted small mb-0">Dibatalkan pada {{ data_get($pesanan, 'cancelled_at') }} WIB</p>
                        @endif
                    </div>
                </div>
            @else
                <ol class="d-flex align-items-center list-unstyled m-0 p-0 position-relative" data-tahap="{{ $tahap }}">
                    <span aria-hidden="true" data-stepper-track class="position-absolute" style="top: 7px; left: 16.6667%; right: 16.6667%; height: 2px; background-color: #DCE5EC; z-index: 0;"></span>
                    <span aria-hidden="true" data-progress="{{ $fraksiProgres * 100 }}" class="position-absolute" style="top: 7px; left: 16.6667%; width: {{ $fraksiProgres * 66.6667 }}%; height: 2px; background-color: #071A2F; z-index: 0;"></span>

                    <li class="d-flex flex-column align-items-center text-center position-relative z-1"
                        style="flex: 1 1 0%; min-width: 0;" data-step="1" data-active="true">
                        <img id="step-1-img" src="{{ $ikonBiru }}" alt="Tahap 1" width="16" height="16"
                            class="mb-2" />
                        <span id="step-1-text" class="small fw-bold text-dark" style="font-size: 12px;">Menunggu<br>Pembayaran</span>
                    </li>

                    <li class="d-flex flex-column align-items-center text-center position-relative z-1"
                        style="flex: 1 1 0%; min-width: 0;" data-step="2" data-active="{{ $tahap >= 2 ? 'true' : 'false' }}">
                        <img id="step-2-img" src="{{ $tahap >= 2 ? $ikonBiru : $ikonPutih }}" alt="Tahap 2" width="16"
                            height="16"
                            class="mb-2 {{ $tahap >= 2 ? '' : 'border border-secondary rounded-circle' }}" />
                        <span id="step-2-text"
                            class="small {{ $tahap >= 2 ? 'fw-bold text-dark' : 'text-muted' }}" style="font-size: 12px;">Pembayaran<br>Berhasil</span>
                    </li>

                    <li class="d-flex flex-column align-items-center text-center position-relative z-1"
                        style="flex: 1 1 0%; min-width: 0;" data-step="3" data-active="{{ $tahap >= 3 ? 'true' : 'false' }}">
                        <img id="step-3-img" src="{{ $tahap >= 3 ? $ikonBiru : $ikonPutih }}" alt="Tahap 3" width="16"
                            height="16"
                            class="mb-2 {{ $tahap >= 3 ? '' : 'border border-secondary rounded-circle' }}" />
                        <span id="step-3-text"
                            class="small {{ $tahap >= 3 ? 'fw-bold text-dark' : 'text-muted' }}" style="font-size: 12px;">Selesai</span>
                    </li>
                </ol>
            @endif
        </section>

        <section aria-label="Kode booking" class="px-3 p-3 bg-light border rounded-4 my-3">
            <p class="text-muted small mb-1 fw-medium">Kode Booking</p>
            <h5 id="info-booking" class="text-dark fw-bold m-0">{{ data_get($pesanan, 'kode_booking', '-') }}</h5>
            <p class="text-muted small mb-1 mt-3 fw-medium">Nomor Invoice</p>
            <div class="d-flex justify-content-between align-items-center gap-2">
                <h6 id="info-invoice" class="text-dark fw-bold m-0">{{ data_get($pesanan, 'invoice', '-') }}</h6>
                @if (data_get($pesanan, 'invoice_url'))
                    <a href="{{ data_get($pesanan, 'invoice_url') }}" class="small fw-semibold text-decoration-none">Lihat Invoice</a>
                @endif
            </div>
        </section>

        <section aria-label="Informasi Pesanan" class="card border-0 shadow-sm rounded-4 p-3 my-3">
            <div class="d-flex flex-column gap-2 mb-3">
                <div class="d-flex justify-content-between align-items-center">
                    <span class="text-muted small">Car</span>
                    <strong id="info-mobil" class="text-dark">{{ data_get($pesanan, 'nama_mobil', '-') }}</strong>
                </div>

                <div class="d-flex justify-content-between align-items-center">
                    <span class="text-muted small">Tanggal</span>
                    <strong id="info-tanggal" class="text-dark">{{ data_get($pesanan, 'tgl_sewa', '-') }}</strong>
                </div>

                <div class="d-flex justify-content-between align-items-center">
                    <span class="text-muted small">Layanan</span>
                    <strong id="info-layanan" class="text-dark">{{ data_get($pesanan, 'layanan', '-') }}</strong>
                </div>

                <div class="d-flex justify-content-between align-items-center">
                    <span class="text-muted small">Penerimaan</span>
                    <strong id="info-penerimaan" class="text-dark">{{ data_get($pesanan, 'penerimaan', '-') }}</strong>
                </div>

                <div class="d-flex justify-content-between align-items-center">
                    <span class="text-muted small">Nama</span>
                    <strong class="text-dark">{{ data_get($pesanan, 'nama_customer', '-') }}</strong>
                </div>

                <div class="d-flex justify-content-between align-items-center">
                    <span class="text-muted small">Nomor HP</span>
                    <strong class="text-dark">{{ data_get($pesanan, 'nomor_hp', '-') }}</strong>
                </div>
            </div>

            <hr class="text-muted opacity-25 my-2">

            <div class="d-flex flex-column gap-2 pt-1">
                <div class="d-flex justify-content-between align-items-center">
                    <span class="text-muted small">Subtotal sewa</span>
                    <strong id="info-subtotal" class="text-dark">{{ data_get($pesanan, 'subtotal', 'Rp 0') }}</strong>
                </div>

                @if (filled(data_get($pesanan, 'biaya_sopir')))
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-muted small">Biaya sopir</span>
                        <strong id="info-biaya-sopir" class="text-dark">{{ data_get($pesanan, 'biaya_sopir') }}</strong>
                    </div>
                @endif

                @if ($pesanan->layanan === 'Dengan Sopir')
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-muted small">Kontak Rental</span>
                        <strong id="info-kontak-sopir" class="text-dark">{{ $pesanan->kontak_sopir }}</strong>
                    </div>
                @endif

                @if (filled(data_get($pesanan, 'denda')))
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-muted small">Nominal Denda Per Jam</span>
                        <strong id="info-denda" class="text-danger">{{ data_get($pesanan, 'denda_perjam') }}</strong>
                    </div>

                    {{-- durasi keterlambatan --}}
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-muted small">Durasi Keterlambatan</span>
                        <strong id="info-denda" class="text-danger">{{ data_get($pesanan, 'durasi_keterlambatan') }}</strong>
                    </div>
                    
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-muted small">Denda keterlambatan</span>
                        <strong id="info-denda" class="text-danger">{{ data_get($pesanan, 'denda') }}</strong>
                    </div>
                @endif

                <hr class="text-muted opacity-25 my-1">

                <div class="d-flex justify-content-between align-items-center">
                    <strong class="text-dark">Total</strong>
                    <strong id="info-total" class="text-dark fs-5">{{ data_get($pesanan, 'total_biaya', 'Rp 0') }}</strong>
                </div>

                <div class="d-flex justify-content-between align-items-center">
                    <span class="text-muted small">Status</span>
                    <strong id="info-status" class="{{ data_get($pesanan, 'dibatalkan') ? 'text-danger' : 'text-success' }}">{{ data_get($pesanan, 'status', '-') }}</strong>
                </div>

                <div class="d-flex justify-content-between align-items-center">
                    <span class="text-muted small">Metode</span>
                    <strong id="info-metode" class="text-dark">{{ data_get($pesanan, 'metode', '-') }}</strong>
                </div>

                <div class="d-flex justify-content-between align-items-center">
                    <span class="text-muted small">Status Pembayaran</span>
                    <strong id="info-status-pembayaran" class="text-dark">{{ data_get($pesanan, 'status_pembayaran', '-') }}</strong>
                </div>
            </div>
        </section>

        @if (data_get($pesanan, 'tautan_pembayaran'))
            <div class="container my-3">
                <a href="{{ data_get($pesanan, 'tautan_pembayaran') }}"
                    class="btn btn-outline-primary w-100 py-3 rounded-4 fw-bold">Lihat Pembayaran</a>
            </div>
        @endif

        <div class="container my-4 pb-5 d-grid gap-3">
            <a href="{{ url('/customer/beranda') }}" class="btn btn-outline-dark py-3 rounded-1 fw-bold"
                style="border-color: #0b1d33;">
                Kembali ke Dashboard
            </a>
        </div>
    </main>
@endsection
