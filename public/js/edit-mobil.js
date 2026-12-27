/* Halaman edit mobil: membuka modal foto dan memperbarui pratinjau foto utama. */
document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    const jenisMobil = document.getElementById('jenis');
    const kapasitasPenumpang = document.getElementById('kapasitas-penumpang');

    if (jenisMobil && kapasitasPenumpang) {
        const petaKapasitas = JSON.parse(jenisMobil.dataset.kapasitasPenumpang || '{}');
        const perbaruiKapasitas = function () {
            if (petaKapasitas[jenisMobil.value] !== undefined) {
                kapasitasPenumpang.value = petaKapasitas[jenisMobil.value];
            }
        };

        jenisMobil.addEventListener('change', perbaruiKapasitas);
        perbaruiKapasitas();
    }

    const statusMobil = document.getElementById('status');
    const kolomTanggalNonaktif = document.getElementById('kolom-tanggal-nonaktif');

    if (statusMobil && kolomTanggalNonaktif) {
        const perbaruiTanggalNonaktif = function () {
            kolomTanggalNonaktif.style.display = statusMobil.value === 'Nonaktif' ? '' : 'none';
        };

        statusMobil.addEventListener('change', perbaruiTanggalNonaktif);
        perbaruiTanggalNonaktif();
    }

    const tombolGantiFoto = document.getElementById('btn-ganti-foto');
    const gambarMobil = document.getElementById('foto-mobil');

    if (!tombolGantiFoto || !window.ModalFotoMobil) {
        return;
    }

    const modalFoto = window.ModalFotoMobil.buat({
        formId: 'form-edit',
        onSimpan: function (fotoUtama) {
            if (fotoUtama && gambarMobil) {
                gambarMobil.src = fotoUtama.src;
            }
        }
    });

    tombolGantiFoto.addEventListener('click', function () {
        if (modalFoto) {
            modalFoto.buka();
        }
    });
});
