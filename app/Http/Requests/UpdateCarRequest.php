<?php

namespace App\Http\Requests;

use App\Enums\CarStatus;
use App\Models\Car;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCarRequest extends FormRequest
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
        /** @var Car|null $mobil */
        $mobil = $this->route('mobil');

        return [
            'merk' => [
                'required',
                'string',
                Rule::in(array_unique([...config('car.merk'), $mobil?->merk])),
            ],
            'nama' => ['required', 'string', 'max:255'],
            'jenis' => ['required', Rule::in(config('car.jenis'))],
            'transmisi' => ['required', Rule::in(config('car.transmisi'))],
            'jenis_bahan_bakar' => ['required', Rule::in(config('car.bahan_bakar'))],
            'tahun_pembuatan' => ['required', 'integer', 'min:1900', 'max:'.(now()->year + 1)],
            'nominal_denda' => ['required', 'integer', 'min:0'],
            'status' => [
                'required',
                Rule::in(CarStatus::editableValues(
                    $mobil?->status === CarStatus::Disewa->value ? CarStatus::Disewa : null
                )),
            ],
            'nonaktif_at' => [
                Rule::requiredIf($this->input('status') === CarStatus::Nonaktif->value),
                'nullable',
                'date',
                'date_format:Y-m-d',
                'after_or_equal:today',
            ],
            'harga' => ['required', 'integer', 'min:0'],
            'plat' => [
                'required',
                'string',
                'max:255',
                Rule::unique('car', 'nomor_polisi')->ignore($mobil?->car_id, 'car_id'),
            ],
            'spesifikasi' => ['required', 'string'],
            'fotos' => ['sometimes', 'array', 'max:8'],
            'fotos.*' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:8192'],
            'foto_utama' => ['nullable', 'integer', 'min:0'],
            'foto_lama' => ['sometimes', 'array', 'max:8'],
            'foto_lama.*' => [
                'nullable',
                'integer',
                Rule::exists('car_photo', 'photo_id')->where('car_id', $mobil?->car_id),
            ],
            'foto_utama_lama' => [
                'nullable',
                'integer',
                Rule::exists('car_photo', 'photo_id')->where('car_id', $mobil?->car_id),
            ],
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
            'nonaktif_at' => 'tanggal nonaktif',
            'harga' => 'harga sewa',
            'plat' => 'nomor polisi',
            'fotos' => 'foto mobil',
            'fotos.*' => 'foto mobil',
        ];
    }
}
