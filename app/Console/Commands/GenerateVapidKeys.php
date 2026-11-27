<?php

namespace App\Console\Commands;

use App\Services\Push\Vapid;
use App\Support\EnvFile;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Makes the VAPID key pair of the order notifications on the team's devices (Web Push) and writes it into .env.
 * The private key is never shown. Made again (--force), every device must turn the notifications on again.
 */
#[Signature('push:vapid {--force : Replace the existing keys (the devices must subscribe again)}')]
#[Description('Create the VAPID keys of the back-office push notifications in .env')]
class GenerateVapidKeys extends Command
{
    public function handle(): int
    {
        if (filled(config('services.webpush.public_key')) && ! $this->option('force')) {
            $this->info('Les clés VAPID existent déjà : rien à faire. (--force pour les remplacer ; chaque appareil devra réactiver les notifications.)');

            return self::SUCCESS;
        }

        $keys = Vapid::generate();

        EnvFile::put(['VAPID_PUBLIC_KEY' => $keys['public'], 'VAPID_PRIVATE_KEY' => $keys['private']]);
        $this->callSilently('config:clear');

        $this->info('Clés VAPID enregistrées dans .env. Les notifications sur téléphone et ordinateur peuvent être activées depuis le menu du back-office.');

        return self::SUCCESS;
    }
}
