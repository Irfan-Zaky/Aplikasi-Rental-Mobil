@extends('layouts.customer')

@section('title', 'Invoice')

@section('body-class', 'd-flex flex-column min-vh-100')
@section('body-style', 'background-color: #f7fafc; color: #071a2f;')

@section('content')
    @php
        $invoice = array_merge([
            'status' => 'Lunas',
            'total' => 'Rp 1.400.000',
            'nomor_invoice' => 'INV-2026-0001',
            'metode' => 'QRIS',
            'kode_booking' => 'BK-7N4X9K',
            'nama_customer' => 'Nama Customer',
            'nama_mobil' => 'Toyota Avanza',
            'tanggal_sewa' => '12–14 Okt 2026',
            'layanan' => 'Lepas Kunci',
            'durasi' => 3,
            'harga_per_hari' => 'Rp 450.000',
            'subtotal' => 'Rp 1.350.000',
            'biaya_tambahan_label' => 'Biaya antar',
            'biaya_tambahan' => 'Rp 50.000',
            'denda' => null,
        ], (array) ($invoice ?? []));

        $kembaliUrl = $invoice['kembali_url'] ?? (request()->filled('id')
            ? route('customer.detail-pesanan', ['id' => request('id')])
            : route('customer.riwayat'));
    @endphp

    <nav class="navbar bg-white py-3 border-bottom">
        <div class="container-fluid position-relative d-flex justify-content-center align-items-center px-3">
            <a href="{{ $kembaliUrl }}" aria-label="Kembali"
                class="position-absolute start-0 ms-3 d-flex align-items-center justify-content-center rounded-circle bg-light text-decoration-none"
                style="width: 34px; height: 34px; color: #071a2f;">
                <svg width="18" height="18" viewBox="0 0 18 18" fill="none">
                    <path d="M11.25 13.5L6.75 9L11.25 4.5" stroke="currentColor" stroke-width="2"
                        stroke-linecap="round" stroke-linejoin="round" />
                </svg>
            </a>
            <h1 class="fs-5 fw-bold m-0">Invoice</h1>
        </div>
    </nav>

    <main class="container-fluid p-3 d-flex flex-column gap-3 flex-grow-1">
        <section class="rounded-4 p-3 d-flex flex-column gap-3 text-white" style="background-color: #071a2f;">
            <div class="d-flex justify-content-between align-items-center">
                <span class="fs-5 fw-bold"><span style="color: #ff9f70;">Go</span>Rental</span>
                <span class="badge rounded-pill d-inline-flex align-items-center gap-1 px-2 py-1"
                    style="background-color: #daf5e6; color: #12633e;">
                    <svg width="12" height="12" viewBox="0 0 13 13" fill="none">
                        <path d="M2.5 6.8L5.2 9.5L10.5 3.8" stroke="currentColor" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    {{ $invoice['status'] }}
                </span>
            </div>
            <div>
                <div class="small" style="color: #c2d6e8;">Total dibayar</div>
                <div class="fs-1 fw-bold lh-sm">{{ $invoice['total'] }}</div>
            </div>
            <div class="d-flex justify-content-between row">
                <div class="small fw-semibold col-6" style="color: #c2d6e8;">{{ $invoice['nomor_invoice'] }}</div>
                <div class="small fw-semibold col-6 text-end" style="color: #c2d6e8;">Dibayar via {{ $invoice['metode'] }}
                </div>
            </div>
        </section>

        <section class="bg-white border rounded-4 p-3 d-flex flex-column gap-2">
            <h2 class="fs-6 fw-bold mb-1">Informasi pesanan</h2>
            <div class="d-flex justify-content-between small"><span class="text-secondary">Kode booking</span><span
                    class="fw-semibold">{{ $invoice['kode_booking'] }}</span></div>
            <div class="d-flex justify-content-between small"><span class="text-secondary">Penyewa</span><span
                    class="fw-semibold">{{ $invoice['nama_customer'] }}</span></div>
            <div class="d-flex justify-content-between small"><span class="text-secondary">Mobil</span><span
                    class="fw-semibold">{{ $invoice['nama_mobil'] }}</span></div>
            <div class="d-flex justify-content-between small"><span class="text-secondary">Tanggal sewa</span><span
                    class="fw-semibold">{{ $invoice['tanggal_sewa'] }}</span></div>
            <div class="d-flex justify-content-between small"><span class="text-secondary">Layanan</span><span
                    class="fw-semibold">{{ $invoice['layanan'] }}</span></div>
            @if ($invoice['layanan'] === 'Dengan Sopir')
                <div class="d-flex justify-content-between small"><span class="text-secondary">Kontak Sopir</span><span
                        class="fw-semibold">{{ $invoice['kontak_sopir'] }}</span></div>
            @endif
        </section>

        <section class="bg-white border rounded-4 p-3 d-flex flex-column gap-2">
            <h2 class="fs-6 fw-bold mb-1">Rincian biaya</h2>
            <div class="d-flex justify-content-between align-items-center small">
                <div>
                    <div class="fw-semibold">Sewa mobil</div>
                    <div class="text-secondary" style="font-size: 12px;">{{ $invoice['durasi'] }} hari ×
                        {{ $invoice['harga_per_hari'] }}</div>
                </div>
                <span class="fw-semibold">{{ $invoice['subtotal'] }}</span>
            </div>
            @if (filled($invoice['biaya_tambahan']))
                <div class="d-flex justify-content-between small">
                    <span class="text-secondary">{{ $invoice['biaya_tambahan_label'] }}</span>
                    <span class="fw-semibold">{{ $invoice['biaya_tambahan'] }}</span>
                </div>
            @endif
            @if (filled($invoice['denda']))
                <div class="d-flex justify-content-between small">
                    <span class="text-secondary">Denda keterlambatan</span>
                    <span class="fw-semibold">{{ $invoice['denda'] }}</span>
                </div>
            @endif
            <hr class="my-1" />
            <div class="d-flex justify-content-between align-items-center">
                <span class="fw-bold small">Total pembayaran</span>
                <span class="fs-6 fw-bold">{{ $invoice['total'] }}</span>
            </div>
        </section>
    </main>

    <footer class="bg-white p-3 border-top">
        <a href="{{ $kembaliUrl }}" class="btn w-100 py-2 rounded-3 fw-bold text-white"
            style="background-color: #071a2f;">Kembali ke detail pesanan</a>
    </footer>
@endsection
