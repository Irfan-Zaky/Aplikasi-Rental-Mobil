<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi form detail layanan (C-11).
 *
 * Aturan berubah tergantung pilihan:
 * - Dengan sopir: alamat penjemputan wajib, metode penerimaan tidak dipakai.
 * - Lepas kunci + diantar: alamat pengantaran wajib.
 * - Lepas kunci + ambil: tidak perlu alamat.
 */
class DetailLayananRequest extends FormRequest
{
    /**
     * Hanya customer yang sudah login yang boleh mengirim form ini.
     */
    public function authorize(): bool
    {
        return $this->user()?->isCustomer() ?? false;
    }

    /**
     * Aturan validasi kondisional sesuai jenis layanan.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $denganSopir = $this->input('layanan') === 'dengan-sopir';

        return [
            'layanan' => ['required', Rule::in(['dengan-sopir', 'lepas-kunci'])],
            // 'exclude' membuang field yang tidak relevan dari hasil validated().
            'alamat_penjemputan' => [$denganSopir ? 'required' : 'exclude', 'string', 'max:255'],
            'metode_penerimaan' => [$denganSopir ? 'exclude' : 'required', Rule::in(['diantar', 'ambil'])],
            'lokasi_pengantaran' => [
                $denganSopir || $this->input('metode_penerimaan') !== 'diantar' ? 'exclude' : 'required',
                'string',
                'max:255',
            ],
        ];
    }
}
