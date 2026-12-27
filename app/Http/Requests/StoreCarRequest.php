<?php

namespace App\Http\Requests;

use App\Enums\CarStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCarRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'merk' => ['required', 'string', Rule::in(config('car.merk'))],
            'nama' => ['required', 'string', 'max:255'],
            'jenis' => ['required', Rule::in(config('car.jenis'))],
            'transmisi' => ['required', Rule::in(config('car.transmisi'))],
            'jenis_bahan_bakar' => ['required', Rule::in(config('car.bahan_bakar'))],
            'tahun_pembuatan' => ['required', 'integer', 'min:1900', 'max:'.(now()->year + 1)],
            'nominal_denda' => ['required', 'integer', 'min:0'],
            'status' => ['required', Rule::in(CarStatus::editableValues())],
            'harga' => ['required', 'integer', 'min:0'],
            'plat' => ['required', 'string', 'max:255', Rule::unique('car', 'nomor_polisi')],
            'spesifikasi' => ['required', 'string'],
            'fotos' => ['required', 'array', 'min:1', 'max:8'],
            'fotos.*' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:8192'],
            'foto_utama' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'merk' => 'merek mobil',
            'nama' => 'nama mobil',
            'jenis' => 'jenis mobil',
            'transmisi' => 'transmisi',
            'jenis_bahan_bakar' => 'jenis bahan bakar',
            'tahun_pembuatan' => 'tahun pembuatan',
            'nominal_denda' => 'nominal denda',
            'harga' => 'harga sewa',
            'plat' => 'nomor polisi',
            'fotos' => 'foto mobil',
            'fotos.*' => 'foto mobil',
        ];
    }
}
