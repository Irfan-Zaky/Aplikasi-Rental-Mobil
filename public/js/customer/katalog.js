/* Halaman katalog: kalender dengan tombol Terapkan, pencarian, dan filter via modal. */
document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    // 1. Kalender rentang tanggal sewa. Enter dipakai untuk menerapkan pilihan.
    const teksMulai = document.getElementById('teks-tgl-mulai');
    const teksSelesai = document.getElementById('teks-tgl-selesai');
    const jangkarKalender = document.getElementById('jangkar-kalender');
    const tombolUbahTanggal = document.getElementById('btn-ubah-tanggal');
    const inputTanggalMulai = document.getElementById('input-tanggal-mulai');
    const inputTanggalSelesai = document.getElementById('input-tanggal-selesai');
    const inputJamMulai = document.getElementById('jam-mulai');
    const tombolTerapkanTanggal = document.getElementById('btn-terapkan-tanggal');
    const infoRentangTanggal = document.getElementById('info-rentang-tanggal');
    let kalenderSewa = null;
    let kalenderSedangDibuka = false;

    function jamMulaiTerisi() {
        return Boolean(inputJamMulai && inputJamMulai.value.trim() !== '');
    }

    function jumlahTanggalTerisi() {
        const adaMulai = Boolean(inputTanggalMulai?.value);
        const adaSelesai = Boolean(inputTanggalSelesai?.value);

        if (adaMulai && adaSelesai) {
            return 2;
        }

        return adaMulai || adaSelesai ? 1 : 0;
    }

    function aturTombolTerapkan(adaRentang) {
        if (tombolTerapkanTanggal) {
            tombolTerapkanTanggal.disabled = !adaRentang;
        }
    }

    function aturInfoTanggal(jumlahTanggal) {
        if (!infoRentangTanggal) {
            return;
        }

        if (jumlahTanggal === 2 && jamMulaiTerisi()) {
            infoRentangTanggal.textContent = 'Rentang tanggal dan jam mulai terpilih. Tekan Terapkan untuk memperbarui status mobil.';
        } else if (jumlahTanggal === 2) {
            infoRentangTanggal.textContent = 'Pilih jam mulai untuk melengkapi waktu sewa.';
        } else if (jumlahTanggal === 1) {
            infoRentangTanggal.textContent = 'Pilih tanggal selesai untuk melengkapi rentang.';
        } else {
            infoRentangTanggal.textContent = 'Pilih tanggal mulai, tanggal selesai, dan jam mulai, lalu tekan Terapkan. Mobil yang sudah dibooking tetap tampil dengan status Disewa.';
        }
    }

    function perbaruiStatusTanggal(jumlahTanggal) {
        aturTombolTerapkan(jumlahTanggal === 2 && jamMulaiTerisi());
        aturInfoTanggal(jumlahTanggal);
    }

    function tampilkanTanggal(instance, tanggalTerpilih) {
        perbaruiStatusTanggal(tanggalTerpilih.length);

        if (tanggalTerpilih.length !== 2) {
            return;
        }

        if (teksMulai && teksSelesai) {
            const jam = jamMulaiTerisi() ? ' ' + inputJamMulai.value.trim() : '';
            const tanggalSelesai = new Date(tanggalTerpilih[1].getTime());
            tanggalSelesai.setDate(tanggalSelesai.getDate() + 1);

            teksMulai.textContent = instance.formatDate(tanggalTerpilih[0], 'd M Y') + jam;
            teksSelesai.textContent = instance.formatDate(tanggalSelesai, 'd M Y') + jam;
        }

        if (inputTanggalMulai && inputTanggalSelesai) {
            inputTanggalMulai.value = instance.formatDate(tanggalTerpilih[0], 'Y-m-d');
            inputTanggalSelesai.value = instance.formatDate(tanggalTerpilih[1], 'Y-m-d');
        }
    }

    if (jangkarKalender && typeof flatpickr === 'function') {
        const tanggalAwal = inputTanggalMulai?.value && inputTanggalSelesai?.value
            ? [inputTanggalMulai.value, inputTanggalSelesai.value]
            : null;

        kalenderSewa = flatpickr(jangkarKalender, {
            mode: 'range',
            minDate: 'today',
            dateFormat: 'Y-m-d',
            defaultDate: tanggalAwal,
            showMonths: 1,
            closeOnSelect: true,
            onChange: function (selectedDates, dateStr, instance) {
                tampilkanTanggal(instance, selectedDates);
            },
            onOpen: function () {
                kalenderSedangDibuka = true;
            },
            onClose: function (selectedDates, dateStr, instance) {
                kalenderSedangDibuka = false;
                tampilkanTanggal(instance, selectedDates);
            }
        });

        if (tombolUbahTanggal) {
            tombolUbahTanggal.addEventListener('click', function () {
                kalenderSewa.open();
            });
        }
    }

    // Sinkronkan status tombol Terapkan dengan tanggal dan jam yang sudah tersimpan di URL.
    perbaruiStatusTanggal(jumlahTanggalTerisi());

    if (inputJamMulai) {
        const sinkronkanJamMulai = function () {
            if (kalenderSewa && kalenderSewa.selectedDates.length === 2) {
                tampilkanTanggal(kalenderSewa, kalenderSewa.selectedDates);
            } else {
                perbaruiStatusTanggal(jumlahTanggalTerisi());
            }
        };

        inputJamMulai.addEventListener('input', sinkronkanJamMulai);
        inputJamMulai.addEventListener('change', sinkronkanJamMulai);
    }

    // 2. Enter pada input filter di modal mengirim form pencarian yang sama.
    const formFilter = document.getElementById('form-filter-katalog');

    function kirimFormFilter() {
        if (!formFilter) {
            return;
        }

        if (typeof formFilter.requestSubmit === 'function') {
            formFilter.requestSubmit();
        } else {
            formFilter.submit();
        }
    }

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Enter' || !kalenderSedangDibuka || !kalenderSewa) {
            return;
        }

        event.preventDefault();

        if (kalenderSewa.selectedDates.length === 2) {
            tampilkanTanggal(kalenderSewa, kalenderSewa.selectedDates);

            if (!jamMulaiTerisi()) {
                window.alert('Pilih jam mulai juga ya!');
                return;
            }

            kalenderSewa.close();
            kirimFormFilter();
        } else {
            window.alert('Pilih tanggal selesai juga ya!');
        }
    });

    document.querySelectorAll('#modal-filter-merk input, #modal-filter-jenis input, #modal-filter-harga input')
        .forEach(function (input) {
            input.addEventListener('keydown', function (event) {
                if (event.key !== 'Enter') {
                    return;
                }

                event.preventDefault();

                const hargaMin = document.getElementById('input-harga-min');
                const hargaMax = document.getElementById('input-harga-max');

                if (hargaMin && hargaMax && hargaMin.value !== '' && hargaMax.value !== '') {
                    if (Number(hargaMin.value) > Number(hargaMax.value)) {
                        const sementara = hargaMin.value;
                        hargaMin.value = hargaMax.value;
                        hargaMax.value = sementara;
                    }
                }

                kirimFormFilter();
            });
        });

    if (formFilter) {
        formFilter.addEventListener('submit', function () {
            const hargaMin = document.getElementById('input-harga-min');
            const hargaMax = document.getElementById('input-harga-max');

            if (hargaMin && hargaMax && hargaMin.value !== '' && hargaMax.value !== '') {
                if (Number(hargaMin.value) > Number(hargaMax.value)) {
                    const sementara = hargaMin.value;
                    hargaMin.value = hargaMax.value;
                    hargaMax.value = sementara;
                }
            }
        });
    }
});
