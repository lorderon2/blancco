<?php

namespace App\Console\Commands;

use App\Integrations\DepartmentOrders;
use App\Integrations\SynchronizeAssignments;
use App\Models\Order;
use App\Models\SyncRun;
use Illuminate\Console\Command;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;

class SyncAssignments extends Command
{
    protected $signature = 'blancco:sync {source : bc lub departments}
        {--run-id= : Wewnętrzny identyfikator nadzorowanego przebiegu BC}
        {--lock-owner= : Właściciel blokady nadzorowanego przebiegu BC}';

    protected $description = 'Synchronizuje skonfigurowane źródło; nie łączy się z wyłączonymi integracjami';

    public function handle(SynchronizeAssignments $bc, DepartmentOrders $departments): int
    {
        $source = $this->argument('source');
        if (! in_array($source, ['bc', 'departments'], true)) {
            $this->error('Nieznane źródło.');

            return self::FAILURE;
        }
        if (! config('blancco.sync_enabled') || ! config('blancco.'.($source === 'bc' ? 'bc' : 'departments').'.enabled') || ! config('blancco.import_from')) {
            $this->warn('Synchronizacja wyłączona lub nie ustawiono BLANCCO_IMPORT_FROM.');

            return self::FAILURE;
        }
        if ($this->option('run-id') !== null) {
            $run = SyncRun::where('source', 'bc')->where('state', 'running')->find($this->option('run-id'));
            $owner = $this->option('lock-owner');
            if ($source !== 'bc' || ! $run || ! is_string($owner) || $owner === '' || ! Cache::restoreLock('blancco:sync:bc', $owner)->isOwnedByCurrentProcess()) {
                $this->error('Brak aktywnego nadzorowanego przebiegu BC.');

                return self::FAILURE;
            }

            return $this->synchronize($source, $run, $bc, $departments);
        }
        $lock = Cache::lock('blancco:sync:'.$source, $source === 'bc' ? 960 : 600);
        if (! $lock->get()) {
            $this->warn('Synchronizacja tego źródła już trwa.');

            return self::FAILURE;
        }
        try {
            if ($source === 'bc') {
                SyncRun::where('source', 'bc')->where('state', 'running')->where('started_at', '<=', now()->subMinutes(15))
                    ->update(['state' => 'failed', 'finished_at' => now(), 'safe_error' => 'Przerwano synchronizację BC po przekroczeniu limitu 15 minut.']);
            }
            $run = SyncRun::create(['source' => $source, 'state' => 'running', 'started_at' => now()]);
            if ($source !== 'bc') {
                return $this->synchronize($source, $run, $bc, $departments);
            }
            $result = Process::path(base_path())->timeout(900)->run([
                PHP_BINARY, base_path('artisan'), 'blancco:sync', 'bc',
                '--run-id='.$run->id, '--lock-owner='.$lock->owner(), '--no-interaction',
            ], function (string $type, string $buffer): void {
                $this->output->write($buffer);
            });
            if ($run->refresh()->state === 'running') {
                $run->update(['state' => 'failed', 'finished_at' => now(), 'safe_error' => 'Proces synchronizacji BC zakończył się bez wyniku. Kolejne uruchomienie ponowi synchronizację.']);

                return self::FAILURE;
            }

            return $result->successful() ? self::SUCCESS : self::FAILURE;
        } catch (ProcessTimedOutException $e) {
            $run->update(['state' => 'failed', 'finished_at' => now(), 'safe_error' => 'Przerwano synchronizację BC po przekroczeniu limitu 15 minut.']);
            $this->error('Przerwano synchronizację BC po 15 minutach. Kolejne uruchomienie ponowi synchronizację.');

            return self::FAILURE;
        } catch (\Throwable $e) {
            if (isset($run)) {
                $run->update(['state' => 'failed', 'finished_at' => now(), 'safe_error' => 'Nie udało się uruchomić procesu synchronizacji.']);
            }
            $this->error('Nie udało się uruchomić procesu synchronizacji.');

            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }

    private function synchronize(string $source, SyncRun $run, SynchronizeAssignments $bc, DepartmentOrders $departments): int
    {
        try {
            $count = 0;
            if ($source === 'departments') {
                $count = $departments->sync();
            } else {
                Order::whereIn('source', ['idosell', 'document'])->where('created_at', '>=', now()->subDays(3))->orderBy('id')->chunkById(50, function ($orders) use ($bc, &$count) {
                    $bc->preload($orders->pluck('document_number')->all());
                    foreach ($orders as $order) {
                        $count += $bc->document($order);
                    }
                });
            }
            $run->update(['state' => $bc->inventoryFailures > 0 ? 'degraded' : 'succeeded', 'finished_at' => now(), 'counts' => ['processed' => $count, 'inventory_unavailable' => $bc->inventoryFailures], 'safe_error' => $bc->inventoryFailures > 0 ? 'Synchronizacja zakończona. Część urządzeń wymaga sprawdzenia danych AIKEN; pozostałe zlecenia są obsługiwane normalnie.' : null]);
            $this->info('Przetworzono: '.$count);

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $run->update(['state' => 'failed', 'finished_at' => now(), 'safe_error' => 'Synchronizacja nie powiodła się. Sprawdź dostępność i konfigurację źródła.', 'counts' => ['processed' => $count ?? 0]]);
            $this->error('Błąd synchronizacji. Szczegóły połączenia i dane licencji nie są logowane.');

            return self::FAILURE;
        }
    }
}
