@extends('layouts.admin', ['active' => 'data-mobil'])

@section('title', 'Tambah Car')

@section('content')
    @include('components.admin-header', [
        'kicker' => 'MANAJEMEN ARMADA',
        'judul' => 'Tambah Mobil',
        'deskripsi' => 'Lengkapi profil kendaraan baru agar siap dipublikasi ke katalog penyewaan',
    ])

    @if ($errors->any())
        <div class="alert alert-danger alert-dismissible fade show rounded-4 shadow-sm" role="alert">
            <strong>Periksa kembali data kendaraan.</strong>
            <ul class="mb-0 mt-2">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif

    <main>
        <div class="container py-4">
            <div class="row g-4 align-items-start">
                <div class="col-12 col-lg-4">
                    <div class="card border-0 shadow-sm rounded-4 p-4 bg-white">
                        <label class="form-label fw-bold" style="color: #0b1d33;">Foto Mobil</label>

                        <div id="preview-foto-profil" class="mb-3 d-none">
                            <img id="preview-foto-profil-img" src="" alt="Foto mobil" class="img-fluid rounded-4 object-fit-cover w-100 shadow-sm" style="height: 220px;" />
                        </div>

                        <div id="kotak-upload-foto" role="button" tabindex="0" class="w-100 bg-white rounded-4 p-4 text-center d-block" style="border: 2px dashed #a0aec0; cursor: pointer;">
                            <img src="{{ asset('img_admin/tambah-mobil/upload-cloud.svg') }}" alt="Upload Icon" class="mb-2" width="30" height="30" />
                            <p class="text-dark small mb-0 fw-medium">Unggah foto mobil</p>
                            <p class="text-muted small mb-0">Tarik file ke area ini atau pilih dari perangkat. JPG/PNG, maksimal 8 MB</p>
                        </div>
                        @error('fotos')
                            <div class="text-danger small mt-2">{{ $message }}</div>
                        @enderror

                        <div class="p-3 rounded-4 d-flex align-items-center gap-3 mt-3" style="background-color: #fff4ee; border-left: 4px solid #ff7a3d;">
                            <p class="mb-0 small" style="color: #5c6b73; font-weight: 500;">
                                Gunakan foto utama dengan kendaraan terlihat penuh. Semua kolom wajib diisi.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-lg-8">
                    <div class="card border-0 shadow-sm rounded-4 p-4 bg-white">
                        <form id="form-tambah" action="{{ route('admin.data-mobil.store') }}" method="POST" enctype="multipart/form-data">
                            @csrf
                            <input type="hidden" name="foto_utama" id="foto-utama" value="" />

                            <header class="mb-4">
                                <h3 class="fw-bold text-dark">Informasi kendaraan</h3>
                                <p class="text-secondary small fw-medium mb-0">Kode mobil akan dibuat otomatis setelah disimpan.</p>
                            </header>

                            <div class="row g-3 mb-3">
                                <div class="col-12 col-md-6">
                                    <label for="merk" class="form-label fw-medium small text-dark">Merk</label>
                                    <select name="merk" id="merk" class="form-select bg-light border-1 py-2 px-3 rounded-pill shadow-sm @error('merk') is-invalid @enderror" required>
                                        <option value="">-- Pilih Merk Mobil --</option>
                                        @foreach (config('car.merk') as $merk)
                                            <option value="{{ $merk }}" @selected(old('merk') === $merk)>{{ $merk }}</option>
                                        @endforeach
                                    </select>
                                    @error('merk')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="col-12 col-md-6">
                                    <label for="nama-mobil" class="form-label fw-medium small text-dark">Nama Mobil</label>
                                    <input type="text" name="nama" id="nama-mobil" class="form-control bg-light border-1 py-2 px-3 rounded-pill shadow-sm @error('nama') is-invalid @enderror" value="{{ old('nama') }}" required />
                                    @error('nama')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="col-12 col-md-6">
                                    <label for="jenis" class="form-label fw-medium small text-dark">Jenis</label>
                                    <select name="jenis" id="jenis" class="form-select bg-light border-1 py-2 px-3 rounded-pill shadow-sm @error('jenis') is-invalid @enderror" data-kapasitas-penumpang="{{ json_encode(config('car.kapasitas_penumpang')) }}" required>
                                        <option value="">Pilih Jenis</option>
                                        @foreach (config('car.jenis') as $jenis)
                                            <option value="{{ $jenis }}" @selected(old('jenis', 'MPV') === $jenis)>{{ $jenis }}</option>
                                        @endforeach
                                    </select>
                                    @error('jenis')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="col-12 col-md-6">
                                    <label for="status" class="form-label fw-medium small text-dark">Status</label>
                                    <select name="status" id="status" class="form-select bg-light border-1 py-2 px-3 rounded-pill shadow-sm @error('status') is-invalid @enderror" required>
                                        <option value="">Pilih Status</option>
                                        @foreach (App\Enums\CarStatus::editable() as $status)
                                            <option value="{{ $status->value }}" @selected(old('status', 'Tersedia') === $status->value)>{{ $status->value }}</option>
                                        @endforeach
                                    </select>
                                    @error('status')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="col-12 col-md-6">
                                    <label for="harga-sewa" class="form-label fw-medium small text-dark">Harga Sewa / hari</label>
                                    <input type="number" name="harga" id="harga-sewa" class="form-control bg-light border-1 py-2 px-3 rounded-pill shadow-sm @error('harga') is-invalid @enderror" value="{{ old('harga', 525000) }}" min="0" required />
                                    @error('harga')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="col-12 col-md-6">
                                    <label for="plat-nomor" class="form-label fw-medium small text-dark">Nomor Polisi</label>
                                    <input type="text" name="plat" id="plat-nomor" class="form-control bg-light border-1 py-2 px-3 rounded-pill shadow-sm @error('plat') is-invalid @enderror" value="{{ old('plat') }}" required />
                                    @error('plat')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="col-12 col-md-6">
                                    <label for="transmisi" class="form-label fw-medium small text-dark">Transmisi</label>
                                    <select name="transmisi" id="transmisi" class="form-select bg-light border-1 py-2 px-3 rounded-pill shadow-sm @error('transmisi') is-invalid @enderror" required>
                                        <option value="">Pilih Transmisi</option>
                                        @foreach (config('car.transmisi') as $transmisi)
                                            <option value="{{ $transmisi }}" @selected(old('transmisi') === $transmisi)>{{ $transmisi }}</option>
                                        @endforeach
                                    </select>
                                    @error('transmisi')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="col-12 col-md-6">
                                    <label for="jenis-bahan-bakar" class="form-label fw-medium small text-dark">Jenis Bahan Bakar</label>
                                    <select name="jenis_bahan_bakar" id="jenis-bahan-bakar" class="form-select bg-light border-1 py-2 px-3 rounded-pill shadow-sm @error('jenis_bahan_bakar') is-invalid @enderror" required>
                                        <option value="">Pilih Jenis Bahan Bakar</option>
                                        @foreach (config('car.bahan_bakar') as $bahan_bakar)
                                            <option value="{{ $bahan_bakar }}" @selected(old('jenis_bahan_bakar') === $bahan_bakar)>{{ $bahan_bakar }}</option>
                                        @endforeach
                                    </select>
                                    @error('jenis_bahan_bakar')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="col-12 col-md-6">
                                    <label for="tahun-pembuatan" class="form-label fw-medium small text-dark">Tahun Kendaraan</label>
                                    <input type="number" name="tahun_pembuatan" id="tahun-pembuatan" class="form-control bg-light border-1 py-2 px-3 rounded-pill shadow-sm @error('tahun_pembuatan') is-invalid @enderror" value="{{ old('tahun_pembuatan') }}" min="1900" max="{{ now()->year + 1 }}" required />
                                    @error('tahun_pembuatan')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="col-12 col-md-6">
                                    <label for="nominal-denda" class="form-label fw-medium small text-dark">Nominal Denda Perjam</label>
                                    <input type="number" name="nominal_denda" id="nominal-denda" class="form-control bg-light border-1 py-2 px-3 rounded-pill shadow-sm @error('nominal_denda') is-invalid @enderror" value="{{ old('nominal_denda') }}" min="0" required />
                                    @error('nominal_denda')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="col-12 col-md-6">
                                    <label for="kapasitas-penumpang" class="form-label fw-medium small text-dark">Kapasitas Penumpang</label>
                                    <input type="number" name="kapasitas_penumpang" id="kapasitas-penumpang" class="form-control bg-light border-1 py-2 px-3 rounded-pill shadow-sm" value="{{ old('kapasitas_penumpang', config('car.kapasitas_penumpang.'.old('jenis', 'MPV'))) }}" readonly />
                                    <div class="form-text small">Terisi otomatis mengikuti jenis mobil.</div>
                                </div>
                            </div>

                            <div class="mb-4">
                                <label for="spesifikasi" class="form-label fw-medium small text-dark">Spesifikasi</label>
                                <textarea name="spesifikasi" id="spesifikasi" class="form-control bg-light border-1 p-3 rounded-4 shadow-sm @error('spesifikasi') is-invalid @enderror" rows="3" required>{{ old('spesifikasi', 'Otomatis, 7 penumpang, bensin, 2023, AC double blower, bagasi luas') }}</textarea>
                                @error('spesifikasi')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="d-flex align-items-center gap-2">
                                <button type="submit" class="btn text-white px-4 py-2 rounded-pill fw-medium shadow-sm" style="background-color: #ff7a3d; border: none;">Simpan Kendaraan</button>
                                <a href="{{ route('admin.data-mobil.index') }}" class="btn btn-outline-secondary px-4 py-2 rounded-pill fw-medium text-dark shadow-sm bg-white text-decoration-none" style="border-color: #cbd5e1;">Batal</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <div class="modal fade" id="modalFotoMobil" tabindex="-1" aria-labelledby="modalFotoMobilLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable" style="max-width: 860px;">
            <div class="modal-content border-0 rounded-4 shadow">
                <div class="modal-header border-0 align-items-start px-4 pt-4 pb-3">
                    <div>
                        <h4 class="modal-title fw-bold" id="modalFotoMobilLabel" style="color: #0b1d33;">Unggah foto mobil</h4>
                        <p class="text-muted small mb-0 mt-1">Tambahkan beberapa foto dan pilih satu sebagai foto utama.</p>
                    </div>
                    <button type="button" class="btn d-flex align-items-center justify-content-center rounded-3 border-0 flex-shrink-0" data-bs-dismiss="modal" aria-label="Tutup" style="width: 36px; height: 36px; background-color: #f4f7fa; color: #64748b; font-size: 20px; line-height: 1;">&times;</button>
                </div>

                <div style="height: 1px; background-color: #e9eef4;"></div>

                <div class="modal-body px-4 py-4">
                    <input type="file" name="fotos[]" form="form-tambah" id="input-foto-modal" class="d-none" accept="image/jpeg,image/png" multiple />

                    <div id="dropzone-foto" class="d-flex flex-wrap align-items-center gap-3 p-3 rounded-4" style="border: 1.5px dashed #cbd5e1; background-color: #f8fafc; cursor: pointer;">
                        <img src="{{ asset('img_admin/tambah-mobil/upload-cloud.svg') }}" alt="" width="52" height="52" class="flex-shrink-0" />
                        <div class="flex-grow-1" style="min-width: 200px;">
                            <p class="fw-semibold mb-1" style="color: #0b1d33; font-size: 14px;">Tarik foto ke sini atau pilih dari perangkat</p>
                            <p class="text-muted small mb-0">Bisa pilih banyak file sekaligus.</p>
                            <p class="text-muted small mb-0">JPG atau PNG. Maks. 8 MB per foto</p>
                        </div>
                        <button type="button" id="btn-tambah-foto" class="btn bg-white rounded-3 px-3 py-2 fw-semibold small flex-shrink-0" style="border: 1px solid #dbe3ec; color: #0b1d33;">+ Tambah foto</button>
                    </div>

                    <div class="d-flex align-items-center gap-2 mt-4 mb-3">
                        <h6 class="fw-bold m-0" style="color: #0b1d33;">Foto dipilih</h6>
                        <span class="badge rounded-pill fw-medium" id="jumlah-foto" style="background-color: #eef2f7; color: #64748b; font-size: 12px; padding: 8px 14px;">0 foto</span>
                    </div>

                    <div class="row g-3" id="daftar-foto"></div>

                    <div class="d-flex align-items-start gap-2 mt-4 p-3 rounded-4" style="background-color: #fff4ee;">
                        <svg class="flex-shrink-0 mt-1" width="15" height="15" viewBox="0 0 24 24" fill="#ff7a3d" xmlns="http://www.w3.org/2000/svg"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87L18.18 22 12 18.56 5.82 22 7 14.14 2 9.27l6.91-1.01L12 2z"/></svg>
                        <p class="small mb-0" style="color: #5c6b73;">
                            Foto berbintang akan muncul di card profil mobil.<br />
                            Simpan perubahan setelah memilih foto utama.
                        </p>
                    </div>
                </div>

                <div style="height: 1px; background-color: #e9eef4;"></div>

                <div class="modal-footer border-0 d-flex flex-wrap justify-content-between align-items-center gap-2 px-4 py-3">
                    <p class="small text-muted m-0" id="status-foto">Belum ada foto dipilih</p>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn bg-white px-4 py-2 rounded-3 fw-semibold" data-bs-dismiss="modal" style="border: 1px solid #dbe3ec; color: #0b1d33;">Cancel</button>
                        <button type="button" id="btn-simpan-foto" class="btn px-4 py-2 rounded-3 fw-semibold text-white" style="background-color: #ff7a3d; border: none;">Save</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/modal-foto-mobil.js') }}"></script>
    <script src="{{ asset('js/tambah-mobil.js') }}"></script>
@endpush
