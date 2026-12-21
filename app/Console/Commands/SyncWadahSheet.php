<?php

namespace App\Console\Commands;

use App\Services\WadahSheetSync;
use Illuminate\Console\Command;

class SyncWadahSheet extends Command
{
    protected $signature = 'sync:wadah-sheet
                            {--commit : Simpan perubahan ke DB dan append ahli myWAP ke sheet (default dry-run)}
                            {--json : Cetak laporan sebagai JSON}';

    protected $description = 'Sync dua hala ahli WADAH antara Google Sheet dan myWAP (mula dari No Ahli 2653)';

    public function handle(WadahSheetSync $sync): int
    {
        $commit = (bool) $this->option('commit');

        try {
            $report = $sync->run($commit);
        } catch (\Throwable $e) {
            $this->error('RALAT: '.$e->getMessage());

            return self::FAILURE;
        }

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        $this->info($commit ? 'SYNC WADAH SHEET — COMMIT' : 'SYNC WADAH SHEET — DRY RUN');
        $this->line("Tab: {$report['tab']} (header baris {$report['header_row']})");
        $this->line("Threshold mula: No Ahli {$report['min_no']}");

        $this->table(['Item', 'Bilangan'], [
            ['Max No Ahli dalam sheet', $report['sheet_max_no']],
            ['Akan diimport dari sheet', count($report['imported'])],
            ['Akan dikemas kini dalam myWAP', count($report['updated'])],
            ['Akan ditambah ke sheet', count($report['appended'])],
            ['Konflik', count($report['conflicts'])],
            ['Di-skip', count($report['skipped'])],
            ['High-water mark (sebelum)', $report['high_water_before']],
            ['High-water mark (selepas)', $report['high_water_after']],
        ]);

        if ($report['imported'] !== []) {
            $this->newLine();
            $this->info('Import dari sheet:');
            $this->table(['Baris', 'No Ahli', 'Nama', 'IC', 'Negeri'], array_map(
                fn (array $row) => [$row['row'], $row['no_ahli'], $row['name'], $row['ic'] ?? '-', $row['wadah_state']],
                $report['imported']
            ));
        }

        if ($report['updated'] !== []) {
            $this->newLine();
            $this->info('Kemas kini dalam myWAP:');
            $this->table(['No Ahli', 'Nama', 'Medan'], array_map(
                fn (array $row) => [$row['no_ahli'], $row['name'], implode(', ', $row['fields'])],
                $report['updated']
            ));
        }

        if ($report['appended'] !== []) {
            $this->newLine();
            $this->info($commit ? 'Ditambah ke sheet:' : 'Akan ditambah ke sheet:');
            $this->table(['No Ahli', 'Nama'], array_map(
                fn (array $row) => [$row['member_no'], $row['name']],
                $report['appended']
            ));
        }

        if ($report['conflicts'] !== []) {
            $this->newLine();
            $this->warn('Konflik (perlu semakan manual):');
            $this->table(['Baris', 'No Ahli', 'Nama', 'Sebab'], array_map(
                fn (array $row) => [$row['row'], $row['no_ahli'], $row['name'], $row['reason']],
                $report['conflicts']
            ));
        }

        if ($report['skipped'] !== []) {
            $this->newLine();
            $this->warn('Di-skip:');
            $this->table(['Baris', 'No Ahli', 'Nama', 'Sebab'], array_map(
                fn (array $row) => [$row['row'], $row['no_ahli'], $row['name'], $row['reason']],
                $report['skipped']
            ));
        }

        if (! $commit) {
            $this->newLine();
            $this->warn('DRY RUN — tiada perubahan dibuat. Jalankan dengan --commit untuk simpan.');
        }

        return self::SUCCESS;
    }
}
