<?php

namespace App\Console\Commands;

use App\Models\Enrollment;
use Illuminate\Console\Command;

class DesinscriptionInactivite extends Command
{
    protected $signature = 'app:desinscription-inactivite';

    protected $description = 'Désinscrit les apprenants inactifs depuis plus de 30 jours';

    public function handle()
    {
        $dateLimite = now()->subDays(30);

        $inscriptions = Enrollment::whereNull('last_activity_at')
            ->orWhere('last_activity_at', '<', $dateLimite)
            ->get();

        $nombre = $inscriptions->count();

        foreach ($inscriptions as $inscription) {
            $inscription->delete();
        }

        $this->info("$nombre désinscription(s) effectuée(s).");

        return Command::SUCCESS;
    }
}