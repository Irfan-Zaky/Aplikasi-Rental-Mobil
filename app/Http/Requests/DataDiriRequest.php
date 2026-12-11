<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi form data diri + dokumen verifikasi (C-12).
 *
 * Gambar dibatasi 2 MB dan hanya jpg/jpeg/png/webp. Penyimpanan file dilakukan
 * di controller ke disk private, bukan di form request.
 */
class DataDiriRequest extends FormRequest
{
    /**
     * Hanya customer yang sudah login yang boleh mengirim form ini.
     */
    public function authorize(): bool
    {
        return $this->user()?->isCustomer() ?? false;
    }

    /**
     * Aturan validasi data diri dan dokumen.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'nama_lengkap' => ['required', 'string', 'max:100'],
            'nomor_hp' => ['required', 'string', 'max:15'],
            'nik' => ['required', 'digits:16'],
            // max:2048 pada file dihitung dalam kilobyte.
            'foto_ktp' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'foto_sim' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'swafoto' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nama_lengkap.required' => 'Nama lengkap wajib diisi.',
            'nama_lengkap.max' => 'Nama lengkap maksimal 100 karakter.',
            'nomor_hp.required' => 'Nomor HP wajib diisi.',
            'nomor_hp.max' => 'Nomor HP maksimal 15 karakter.',
            'nik.required' => 'NIK wajib diisi.',
            'nik.digits' => 'NIK harus terdiri dari 16 digit angka.',
            'foto_ktp.required' => 'Foto KTP wajib diunggah.',
            'foto_ktp.image' => 'Foto KTP harus berupa gambar.',
            'foto_ktp.mimes' => 'Foto KTP harus berformat jpg, jpeg, png, atau webp.',
            'foto_ktp.max' => 'Foto KTP maksimal 2048 KB.',
            'foto_sim.required' => 'Foto SIM wajib diunggah.',
            'foto_sim.image' => 'Foto SIM harus berupa gambar.',
            'foto_sim.mimes' => 'Foto SIM harus berformat jpg, jpeg, png, atau webp.',
            'foto_sim.max' => 'Foto SIM maksimal 2048 KB.',
            'swafoto.required' => 'Swafoto wajib diunggah.',
            'swafoto.image' => 'Swafoto harus berupa gambar.',
            'swafoto.mimes' => 'Swafoto harus berformat jpg, jpeg, png, atau webp.',
            'swafoto.max' => 'Swafoto maksimal 2048 KB.',
        ];
    }
}
