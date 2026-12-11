<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Presentation\BoutiqueDataset;
use App\Services\Presentation\DatabaseBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class PreparePresentation extends Command
{
    protected $signature = 'presentation:prepare
        {--database-name= : Exact configured database name; required before any write}
        {--refresh-images : Update catalogue pictures and clear stock approvals, keeping stock and sales}
        {--apply : Back up the database and replace business records with fictional boutique data}';

    protected $description = 'Preview or install a boutique presentation dataset while preserving every user account';

    public function handle(BoutiqueDataset $dataset, DatabaseBackup $backup): int
    {
        $backupPath = null;
        $wasDown = app()->isDownForMaintenance();
        $enteredMaintenance = false;
        try {
            $database = DB::connection()->getDatabaseName();
            $this->line('Database: '.$database.' ('.DB::getDriverName().')');
            if (! $this->option('database-name') || $this->option('database-name') !== $database) {
                $this->error('Specify --database-name with the exact configured database name. Nothing was replaced.');

                return self::FAILURE;
            }
            $actor = $dataset->actor();
            $this->line('All '.User::count().' existing accounts, passwords, roles and profiles will be retained.');
            $this->line('History cashier/manager: '.$actor->name);
            if ($this->option('refresh-images')) {
                $this->info('Update the 36 presentation product pictures and remove stock approvals. Keep products, quantities, sales, cash history and accounts.');
            } else {
                $this->warn('Presentation-only fictional records: 36 products, 6 categories, 28 sales over 14 days, expenses and an expense request.');
                $this->line('Expected final stock: 531 units; 4 low-stock products, including 1 sold-out product.');
            }
            $this->table(['Business table', 'Current records'], collect($dataset->counts())->map(fn ($count, $table) => [$table, $count])->values()->all());
            if (! $this->option('apply')) {
                $this->info('Preview only. Add --apply to create a full private SQL backup and install this dataset.');

                return self::SUCCESS;
            }
            if (! $wasDown) {
                if (Artisan::call('down', ['--retry' => 60]) !== 0) {
                    throw new \RuntimeException('Could not enter maintenance mode. Nothing was replaced.');
                }
                $enteredMaintenance = true;
            }
            $backupPath = $backup->create();
            $this->info('Full SQL backup: '.$backupPath);
            $this->line('Backup SHA-256: '.hash_file('sha256', $backupPath));
            $result = $this->option('refresh-images') ? $dataset->refreshImages() : $dataset->replace();
            $this->info($this->option('refresh-images') ? 'Pictures updated and stock approvals cleared. Sales and stock quantities were retained.' : 'Presentation data installed. Existing accounts were not modified.');
            foreach ($result as $name => $value) {
                $this->line($name.': '.$value);
            }
            try {
                Cache::forget('bell.running_events');
            } catch (Throwable $cacheError) {
                report($cacheError);
                $this->warn('Data was installed, but cache clearing failed. Run php artisan optimize:clear.');
            }

            return self::SUCCESS;
        } catch (Throwable $error) {
            report($error);
            $this->error($error->getMessage());
            if ($backupPath) {
                $this->line('Your pre-reset backup is retained at: '.$backupPath);
            }

            return self::FAILURE;
        } finally {
            if ($enteredMaintenance) {
                Artisan::call('up');
            }
        }
    }
}
