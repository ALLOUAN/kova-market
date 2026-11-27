<?php

namespace Tests\Feature;

use App\Console\Commands\FinishDeploy;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class FinishDeployTest extends TestCase
{
    protected function tearDown(): void
    {
        File::deleteDirectory(FinishDeploy::directory());

        parent::tearDown();
    }

    public function test_nothing_happens_without_a_pending_deployment(): void
    {
        $this->artisan('deploy:finish')->assertSuccessful();

        $this->assertFileDoesNotExist(FinishDeploy::directory().'/last.log');
    }

    public function test_a_pending_deployment_is_taken_once_and_never_builds_caches_outside_production(): void
    {
        File::ensureDirectoryExists(FinishDeploy::directory());
        File::put(FinishDeploy::directory().'/pending', '2026-11-27-meta-purchase');

        $this->artisan('deploy:finish')->assertSuccessful();

        $this->assertFileDoesNotExist(FinishDeploy::directory().'/pending');
        $log = File::get(FinishDeploy::directory().'/last.log');
        $this->assertStringContainsString('2026-11-27-meta-purchase', $log);
        $this->assertStringContainsString('IGNORÉ', $log);
        $this->assertFileDoesNotExist(base_path('bootstrap/cache/config.php'));
    }

    public function test_it_runs_every_minute(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('deploy:finish');
    }
}
