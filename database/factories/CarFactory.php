<?php

namespace Database\Factories;

use App\Models\Car;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Car>
 */
class CarFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $jenis = fake()->randomElement(config('car.jenis'));

        return [
            'kode_mobil' => 'MOB-'.fake()->unique()->numerify('########'),
            'merk' => fake()->randomElement(['Toyota', 'Daihatsu', 'Honda']),
            'nama_mobil' => fake()->randomElement(['Avanza', 'Xenia', 'Brio', 'BR-V']),
            'jenis' => $jenis,
            'status' => fake()->randomElement(['Tersedia', 'Disewa', 'Perbaikan', 'Nonaktif']),
            'harga_sewa' => fake()->numberBetween(300000, 900000),
            'nomor_polisi' => 'B '.fake()->unique()->numerify('#### ABC'),
            'spesifikasi' => fake()->sentence(),
            'tahun_pembuatan' => fake()->numberBetween(2018, 2025),
            'jenis_bahan_bakar' => fake()->randomElement(config('car.bahan_bakar')),
            'kapasitas_penumpang' => config('car.kapasitas_penumpang.'.$jenis),
            'transmisi' => fake()->randomElement(config('car.transmisi')),
            'nominal_denda' => 50000,
        ];
    }
}
