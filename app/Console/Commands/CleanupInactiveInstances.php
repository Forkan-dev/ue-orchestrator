<?php

namespace App\Console\Commands;

use App\Services\InstanceOrchestrationService;
use Illuminate\Console\Command;

class CleanupInactiveInstances extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'pixel-streaming:cleanup';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Clean up inactive pixel streaming instances';

    /**
     * Execute the console command.
     */
    public function handle(InstanceOrchestrationService $orchestrationService)
    {
        $this->info('Starting cleanup of inactive instances...');

        try {
            $count = $orchestrationService->cleanupInactiveInstances();

            if ($count > 0) {
                $this->info("Successfully cleaned up {$count} inactive instance(s).");
            } else {
                $this->info('No inactive instances found.');
            }

            return Command::SUCCESS;
        } catch (\Exception $e) {
            $this->error('Failed to cleanup instances: ' . $e->getMessage());
            return Command::FAILURE;
        }
    }
}
