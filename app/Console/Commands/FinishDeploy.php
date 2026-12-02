<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Ends a deployment made by FTP (deploy/ftp-deploy.sh), on a hosting without SSH: the files are sent, then an empty
 * "pending" file last; the scheduler, run every minute by the host's cron, finds it and runs what SSH would have run
 * (migrations, caches). What happened is written to storage/app/private/deploy/last.log, read back by the script.
 * Outside production only the pending file is removed: the caches are never built on a developer's machine.
 */
#[Signature('deploy:finish')]
#[Description('Run migrations and rebuild the caches after an FTP deployment (when storage/app/private/deploy/pending exists)')]
class FinishDeploy extends Command
{
    /** Commands run in this order; the first failure stops the others (the site keeps its previous caches). */
    public const STEPS = [
        ['migrate', ['--force' => true]],
        ['optimize', []],
        ['filament:optimize', []],
    ];

    /** The one-off commands a deployment may ask for (deploy/ftp-deploy.sh --run "…"). */
    public const RUNNABLE = ['orders:cancel'];

    public static function directory(): string
    {
        return storage_path('app/private/deploy');
    }

    public function handle(): int
    {
        $pending = self::directory().'/pending';

        if (! File::exists($pending)) {
            return self::SUCCESS;
        }

        // Removed first: a step that fails is not retried every minute.
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) File::get($pending)))));
        File::delete($pending);
        $label = $lines[0] ?? '';
        // Next lines "artisan <command>": one-off commands run after the caches (the hosting has no SSH).
        $commands = array_values(array_filter(array_map(
            fn (string $line) => str_starts_with($line, 'artisan ') ? trim(substr($line, 8)) : null,
            array_slice($lines, 1),
        )));

        $log = ['['.now()->toDateTimeString().'] Déploiement '.($label ?: 'sans nom')];

        // A command that is not permitted stops everything before anything runs.
        foreach ($commands as $command) {
            if (! in_array(strtok($command, ' '), self::RUNNABLE, true)) {
                $log[] = "$ php artisan $command → REFUSÉ (commandes permises : ".implode(', ', self::RUNNABLE).')';
                $log[] = 'ÉCHEC';

                return $this->finish($log, self::FAILURE);
            }
        }

        if (! app()->isProduction()) {
            $log[] = 'IGNORÉ : environnement '.app()->environment().' (les caches ne sont construits qu’en production).';

            return $this->finish($log, self::SUCCESS);
        }

        foreach (self::STEPS as [$command, $options]) {
            try {
                $code = Artisan::call($command, $options + ['--no-interaction' => true]);
                $log[] = "$ php artisan $command → ".($code === 0 ? 'OK' : "code $code");
                $log[] = trim(Artisan::output());
            } catch (Throwable $exception) {
                $code = 1;
                $log[] = "$ php artisan $command → ERREUR : ".$exception->getMessage();
            }

            if ($code !== 0) {
                $log[] = 'ÉCHEC';

                return $this->finish($log, self::FAILURE);
            }
        }

        foreach ($commands as $command) {
            try {
                $code = Artisan::call($command.' --no-interaction');
                $log[] = "$ php artisan $command → ".($code === 0 ? 'OK' : "code $code");
                $log[] = trim(Artisan::output());
            } catch (Throwable $exception) {
                $code = 1;
                $log[] = "$ php artisan $command → ERREUR : ".$exception->getMessage();
            }

            if ($code !== 0) {
                $log[] = 'ÉCHEC';

                return $this->finish($log, self::FAILURE);
            }
        }

        $log[] = 'TERMINÉ';

        return $this->finish($log, self::SUCCESS);
    }

    /**
     * @param  list<string>  $log
     */
    private function finish(array $log, int $code): int
    {
        File::put(self::directory().'/last.log', implode(PHP_EOL, array_filter($log)).PHP_EOL);
        $this->line(implode(PHP_EOL, $log));

        return $code;
    }
}
