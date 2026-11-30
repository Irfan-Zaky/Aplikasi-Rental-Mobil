<?php

namespace App\Console\Commands;

use App\Enums\CarStatus;
use App\Models\Car;
use App\Services\Car\CarDeactivationService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

#[Signature('mobils:deactivate-scheduled')]
#[Description('Menonaktifkan mobil yang tanggal nonaktif terjadwalnya sudah tiba.')]
class DeactivateScheduledCarsCommand extends Command
{
    public function __construct(private readonly CarDeactivationService $deactivationService)
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $now = now();
        $dinonaktifkan = 0;

        Car::query()
            ->where('status', '!=', CarStatus::Nonaktif->value)
            ->whereNotNull('nonaktif_at')
            ->where('nonaktif_at', '<=', $now)
            ->chunkById(100, function (Collection $mobils) use ($now, &$dinonaktifkan): void {
                foreach ($mobils as $mobil) {
                    DB::transaction(function () use ($mobil, $now, &$dinonaktifkan): void {
                        $mobilTerkunci = Car::whereKey($mobil->car_id)->lockForUpdate()->first();

                        if (
                            $mobilTerkunci === null
                            || $mobilTerkunci->status === CarStatus::Nonaktif->value
                            || $mobilTerkunci->nonaktif_at === null
                        ) {
                            return;
                        }

                        $tanggalEfektif = $this->deactivationService->tanggalEfektif(
                            $mobilTerkunci,
                            $mobilTerkunci->nonaktif_at,
                        );

                        if ($tanggalEfektif->greaterThan($now)) {
                            $mobilTerkunci->update(['nonaktif_at' => $tanggalEfektif]);

                            return;
                        }

                        $mobilTerkunci->update(['status' => CarStatus::Nonaktif->value]);
                        $dinonaktifkan++;
                    });
                }
            });

        $this->info("{$dinonaktifkan} mobil dinonaktifkan otomatis.");

        return self::SUCCESS;
    }
}
