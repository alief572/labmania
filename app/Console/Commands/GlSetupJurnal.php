<?php

namespace App\Console\Commands;

use App\Support\JurnalAll;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Menyiapkan satu baris counter nomor jurnal di DB GL (pastibisa_tb_cabang, nocab 101) agar Jurnal All dapat memposting.
 * Simulasi secara default; --terapkan menulis. Idempoten: tidak menimpa baris yang sudah ada.
 */
class GlSetupJurnal extends Command
{
    protected $signature = 'gl:setup-jurnal {--terapkan : Tulis ke database GL (tanpa ini hanya simulasi)}';

    protected $description = 'Siapkan baris counter nomor jurnal di DB GL untuk Jurnal All (simulasi dulu)';

    public function handle(): int
    {
        $gl = DB::connection(config('labmania.coa_connection'));
        foreach (['javh', 'jarh', 'japh', 'jurnal', 'pastibisa_tb_cabang'] as $table) {
            if (! $gl->getSchemaBuilder()->hasTable($table)) {
                $this->error("Tabel {$table} tidak ada di DB GL {$gl->getDatabaseName()}.");

                return self::FAILURE;
            }
        }
        $row = $gl->table('pastibisa_tb_cabang')->where('nocab', JurnalAll::NOCAB)->first();
        if ($row) {
            $this->info("Baris counter sudah ada (nomorJC={$row->nomorJC}, nobum=".($row->nobum ?? 0).', nobuk='.($row->nobuk ?? 0).'). Tidak ada yang diubah.');

            return self::SUCCESS;
        }
        $this->line('Akan mengisi pastibisa_tb_cabang: nocab='.JurnalAll::NOCAB.', subcab='.JurnalAll::SUBCAB.', kdcab='.JurnalAll::NOCAB.', counter 0 di '.$gl->getDatabaseName().'.');
        if (! $this->option('terapkan')) {
            $this->warn('Simulasi saja. Jalankan ulang dengan --terapkan untuk menulis.');

            return self::SUCCESS;
        }
        $columns = collect($gl->select('SHOW COLUMNS FROM pastibisa_tb_cabang'))->keyBy('Field');
        $data = [];
        foreach ($columns as $name => $c) {
            if ($c->Default === null && $c->Null === 'NO' && ! str_contains((string) $c->Extra, 'auto_increment')) {
                $data[$name] = preg_match('/int|double|float|decimal/i', $c->Type) ? 0 : '';
            }
        }
        $data = array_merge($data, ['nocab' => JurnalAll::NOCAB, 'subcab' => JurnalAll::SUBCAB, 'kdcab' => JurnalAll::NOCAB, 'cabang' => 'Labmania', 'namacabang' => 'Labmania', 'lastupdate' => now()->toDateString(),
            'nomorJC' => 0, 'nobum' => 0, 'nobuk' => 0]);
        $gl->table('pastibisa_tb_cabang')->insert(array_intersect_key($data, $columns->all()));
        $this->info('Baris counter dibuat.');

        return self::SUCCESS;
    }
}
