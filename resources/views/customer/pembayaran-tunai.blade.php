@extends('layouts.customer')

@section('title', 'Pembayaran Tunai')

@section('content')
    <header class="text-center mb-4">
        <h5 class="fw-bold text-dark m-0">Pembayaran Tunai</h5>
    </header>

    <main id="tunai-payment" class="d-flex flex-column gap-3"
        data-status-url="{{ route('customer.pembayaran.status', ['id' => $rentalId]) }}"
        data-dashboard-url="{{ route('customer.beranda') }}" data-expires-at="{{ $waktuBerakhir ?? '' }}">

        <div id="tunai-pending" class="d-flex flex-column gap-3">
            <section class="card rounded-4 border p-4 shadow-sm text-center">
                <span class="text-muted small mb-1">Kode Pembayaran</span>
                <strong class="fs-4 fw-bold text-dark tracking-wide my-1">{{ $kodePembayaran ?? 'TNI-XXXX-XXXX' }}</strong>
                <span class="text-muted small">Tunjukkan kode ini kepada admin</span>
            </section>

            <section class="card rounded-4 border p-3 shadow-sm">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="text-muted small">Total pembayaran</span>
                    <strong id="tunai-total" class="fw-bold text-dark">{{ $totalBiaya ?? 'Rp 0' }}</strong>
                </div>
                <hr class="my-2 text-muted opacity-25">
                <div class="d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center gap-2">
                        <img src="{{ asset('img/tunai/clock-3.svg') }}" alt="clock" width="18" height="18" />
                        <span class="text-warning-emphasis small fw-medium">Batas waktu
                            {{ $batasWaktuLabel ?? '3 jam' }}</span>
                    </div>
                    <strong id="tunai-timer" class="text-warning-emphasis fw-bold">{{ $sisaWaktu ?? '02:59:59' }}</strong>
                </div>
            </section>

            <section class="card rounded-4 border p-4 shadow-sm">
                <h6 class="fw-bold mb-3 text-dark">Instruksi</h6>
                <ol class="list-unstyled text-muted small mb-0 d-flex flex-column gap-2">
                    <li>1. Datang ke garasi sebelum kode kedaluwarsa.</li>
                    <li>2. Tunjukkan kode pembayaran kepada admin.</li>
                    <li>3. Bayar tunai sesuai total pembayaran.</li>
                </ol>
            </section>

            <a href="https://maps.google.com/?q=Garasi+RodaKita+Batam" class="text-decoration-none">
                <div class="card rounded-4 border p-3 shadow-sm text-dark">
                    <span class="text-muted small fw-semibold mb-2 d-block">Lokasi Garasi</span>
                    <div class="d-flex align-items-center justify-content-between">
                        <div class="d-flex align-items-center gap-3">
                            <div class="p-2 rounded-circle bg-warning bg-opacity-15">
                                <img src="{{ asset('img/tunai/map-pin.svg') }}" alt="map" width="22"
                                    height="22" />
                            </div>
                            <div>
                                <strong class="d-block fs-6 text-dark">Garasi Gorental Batam</strong>
                                <small class="text-muted">Jl. Raja Haji Fisabilillah No. 28</small>
                            </div>
                        </div>
                        <span class="text-muted fs-5 fw-bold">&rsaquo;</span>
                    </div>
                </div>
            </a>

            <div class="mt-2">
                <a href="{{ url('/customer/katalog') }}"
                    class="btn btn-outline-dark w-100 py-3 rounded-pill fw-bold text-decoration-none d-flex align-items-center justify-content-center"
                    style="border-color: #0b1d33; color: #0b1d33;">
                    Kembali ke Dashboard
                </a>
            </div>
        </div>

        <section id="pembayaran-gagal" class="card rounded-4 border border-danger p-4 shadow-sm text-center d-none">
            <div class="d-flex justify-content-center mb-3">
                <span class="d-flex align-items-center justify-content-center rounded-circle bg-danger bg-opacity-10"
                    style="width: 72px; height: 72px;">
                    <span class="text-danger fw-bold fs-3">!</span>
                </span>
            </div>
            <h6 class="fw-bold text-dark mb-2">Pembayaran gagal</h6>
            <p class="text-muted small mb-3">
                Batas waktu pembayaran telah habis. Pesanan dibatalkan otomatis.
            </p>
            <p class="text-muted small mb-3">Anda akan diarahkan ke dashboard secara otomatis.</p>
            <a href="{{ route('customer.beranda') }}"
                class="btn btn-outline-dark w-100 py-3 rounded-pill fw-bold text-decoration-none"
                style="border-color: #0b1d33; color: #0b1d33;">
                Ke Dashboard Sekarang
            </a>
        </section>
    </main>
@endsection

@push('scripts')
    <script>
        (() => {
            const root = document.getElementById('tunai-payment');
            if (!root) {
                return;
            }

            const elemenTimer = document.getElementById('tunai-timer');
            const statusUrl = root.dataset.statusUrl;
            const dashboardUrl = root.dataset.dashboardUrl;
            let waktuBerakhir = Date.parse(root.dataset.expiresAt || '');
            let timerHitungMundur = null;
            let timerPolling = null;
            let dialihkan = false;
            let sedangMemeriksa = false;

            const tampilkanGagal = () => {
                if (dialihkan) {
                    return;
                }

                dialihkan = true;

                if (timerPolling !== null) {
                    window.clearInterval(timerPolling);
                }

                if (timerHitungMundur !== null) {
                    window.clearInterval(timerHitungMundur);
                }

                document.getElementById('tunai-pending')?.classList.add('d-none');
                document.getElementById('pembayaran-gagal')?.classList.remove('d-none');

                window.setTimeout(() => {
                    window.location.assign(dashboardUrl);
                }, 2500);
            };

            const formatSisaWaktu = (sisaDetik) => {
                const jam = Math.floor(sisaDetik / 3600);
                const menit = Math.floor((sisaDetik % 3600) / 60);
                const detik = sisaDetik % 60;

                return [jam, menit, detik]
                    .map((nilai) => String(nilai).padStart(2, '0'))
                    .join(':');
            };

            const periksaStatus = async () => {
                if (dialihkan || sedangMemeriksa) {
                    return;
                }

                sedangMemeriksa = true;

                try {
                    const response = await fetch(statusUrl, {
                        credentials: 'same-origin',
                        cache: 'no-store',
                        headers: {
                            Accept: 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                    });

                    if (!response.ok) {
                        return;
                    }

                    const data = await response.json();

                    if (data.expired === true) {
                        tampilkanGagal();
                        return;
                    }

                    // Samakan jam browser dengan batas waktu versi server.
                    const batasServer = Date.parse(data.expires_at || '');
                    if (Number.isFinite(batasServer) && batasServer > waktuBerakhir) {
                        waktuBerakhir = batasServer;
                        mulaiHitungMundur();
                    }
                } catch (error) {
                    // Poll berikutnya akan mencoba lagi bila jaringan sementara gagal.
                } finally {
                    sedangMemeriksa = false;
                }
            };

            const mulaiHitungMundur = () => {
                if (!elemenTimer || !Number.isFinite(waktuBerakhir) || dialihkan) {
                    return;
                }

                const perbaruiHitungMundur = () => {
                    const sisaDetik = Math.max(0, Math.floor((waktuBerakhir - Date.now()) / 1000));
                    elemenTimer.textContent = formatSisaWaktu(sisaDetik);

                    if (sisaDetik === 0) {
                        window.clearInterval(timerHitungMundur);
                        timerHitungMundur = null;
                        periksaStatus();
                    }
                };

                if (timerHitungMundur !== null) {
                    window.clearInterval(timerHitungMundur);
                }

                perbaruiHitungMundur();
                timerHitungMundur = window.setInterval(perbaruiHitungMundur, 1000);
            };

            mulaiHitungMundur();
            timerPolling = window.setInterval(periksaStatus, 3000);
        })();
    </script>
@endpush
