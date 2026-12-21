<?php

namespace App\Console\Commands;

use App\Support\Permissions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Memberi semua menu dan aksi yang tersedia kepada setiap role yang sedang dipakai user, tanpa mengubah hak satu per satu.
 * Hanya MENAMBAH baris ms_group_akses yang belum ada; hak lama tidak disentuh. Setiap baris yang ditambah dicatat di file
 * manifest, dan --batalkan menghapus persis baris itu saja sehingga hak role kembali seperti sebelum dijalankan.
 * Tanpa --terapkan / --batalkan hanya simulasi. Role superadmin (id 1) dilewati karena sudah melewati semua pengecekan.
 * Menu activity_log dilewati: aksesnya dibatasi ACTIVITY_LOG_ROLE_IDS, bukan hak menu.
 */
class BukaSemuaMenu extends Command
{
    protected $signature = 'labmania:buka-semua-menu
        {--terapkan : Tulis ke database dan simpan manifest (tanpa ini hanya simulasi)}
        {--batalkan= : Path file manifest; hapus baris yang dulu ditambah (tanpa --terapkan hanya simulasi)}';

    protected $description = 'Beri semua menu ke semua role yang dipakai user, dengan manifest untuk rollback (simulasi dulu)';

    public function handle(): int
    {
        $db = DB::connection()->getDatabaseName();
        $apply = (bool) $this->option('terapkan');
        $undo = $this->option('batalkan');

        if (str_ends_with($db, '_test')) {
            $this->error("Tolak: database '$db' adalah database test.");

            return self::FAILURE;
        }
        if (($apply || $undo) && $this->unconfirmedMain($db)) {
            $this->error("Tolak: menulis ke '$db' perlu ALLOW_DB_LABMANIA_MIGRATION=1 (sama seperti migrasi).");

            return self::FAILURE;
        }

        return $undo ? $this->rollback($db, (string) $undo, $apply) : $this->grant($db, $apply);
    }

    private function unconfirmedMain(string $db): bool
    {
        return $db === 'db_labmania' && getenv('ALLOW_DB_LABMANIA_MIGRATION') !== '1';
    }

    private function grant(string $db, bool $apply): int
    {
        $roles = DB::table('user_groups as ug')->join('users as u', 'u.id_user', '=', 'ug.id_user')
            ->join('groups as g', 'g.id_group', '=', 'ug.id_group')
            ->whereRaw('IFNULL(u.deleted, 0) = 0')->where('ug.id_group', '<>', 1)
            ->groupBy('g.id_group', 'g.nm_group')->orderBy('g.id_group')
            ->get(['g.id_group', 'g.nm_group', DB::raw('COUNT(DISTINCT ug.id_user) AS n_user')]);
        $menus = DB::table('ms_menu')->where('aktif', 1)->where('kode', '<>', 'activity_log')->get(['id', 'kode']);
        $catalogue = Permissions::catalogue($menus);
        $raw = Permissions::rawActions();

        $added = [];
        $summary = [];
        foreach ($roles as $role) {
            $existing = DB::table('ms_group_akses')->where('id_group', $role->id_group)->get(['id_menu', 'aksi'])
                ->groupBy('id_menu')->map(fn ($rows) => $rows->pluck('aksi')->all())->all();
            $count = 0;
            foreach ($menus as $menu) {
                foreach ($catalogue[$menu->id] as $action) {
                    $names = Permissions::ACTIONS[$action];
                    if (array_intersect($names, $existing[$menu->id] ?? [])) {
                        continue;
                    }
                    $name = $action === 'Manage' && ! in_array('ubah', $raw[$menu->id] ?? [], true) ? 'aktif' : $names[0];
                    $added[] = ['id_group' => (int) $role->id_group, 'id_menu' => (int) $menu->id, 'aksi' => $name];
                    $count++;
                }
            }
            $summary[] = [$role->id_group, $role->nm_group, $role->n_user, count($existing) ? array_sum(array_map('count', $existing)) : 0, $count];
        }

        $this->info(($apply ? 'Mode TERAPKAN' : 'Mode SIMULASI (tidak ada yang ditulis)')." pada database '$db'");
        $this->table(['Role', 'Nama', 'User aktif', 'Hak sekarang', 'Akan ditambah'], $summary);
        $this->line('Total baris ditambah: '.count($added));
        if (! $apply) {
            $this->comment('Tambahkan --terapkan untuk menulis. Manifest rollback dibuat otomatis saat itu.');

            return self::SUCCESS;
        }
        if (! $added) {
            $this->info('Tidak ada yang perlu ditambah; manifest tidak dibuat.');

            return self::SUCCESS;
        }

        // Manifest ditulis SEBELUM database diubah: kalau penulisan gagal tidak ada perubahan tanpa catatan.
        $path = storage_path('app/buka-semua-menu-'.$db.'-'.date('Ymd-His').'.json');
        $json = json_encode(['database' => $db, 'host' => config('database.connections.'.config('database.default').'.host'),
            'dibuat' => date('c'), 'rows' => $added], JSON_PRETTY_PRINT);
        if (file_put_contents($path, $json) === false) {
            $this->error('Gagal menulis manifest; database tidak diubah.');

            return self::FAILURE;
        }
        DB::transaction(function () use ($added) {
            foreach (array_chunk($added, 500) as $chunk) {
                DB::table('ms_group_akses')->insert($chunk);
            }
        });
        $this->info('Selesai. Manifest rollback: '.$path);
        $this->line('Batalkan dengan: php artisan labmania:buka-semua-menu --batalkan="'.$path.'" --terapkan');

        return self::SUCCESS;
    }

    private function rollback(string $db, string $path, bool $apply): int
    {
        $manifest = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        if (! is_array($manifest) || ! isset($manifest['rows'], $manifest['database'])) {
            $this->error("Manifest tidak ditemukan atau tidak valid: $path");

            return self::FAILURE;
        }
        if ($manifest['database'] !== $db) {
            $this->error("Tolak: manifest dibuat untuk database '{$manifest['database']}', koneksi sekarang '$db'.");

            return self::FAILURE;
        }

        // Dikelompokkan per role+aksi dengan daftar menu agar jumlah query kecil (database bisa di server jauh).
        $groups = [];
        foreach ($manifest['rows'] as $row) {
            $groups[$row['id_group'].':'.$row['aksi']][] = $row['id_menu'];
        }
        $present = 0;
        $perRole = [];
        // Nama database bisa sama di beberapa server, jadi host juga harus cocok.
        $host = config('database.connections.'.config('database.default').'.host');
        if (($manifest['host'] ?? null) !== $host) {
            $this->error("Tolak: manifest dibuat di host '".($manifest['host'] ?? '?')."', koneksi sekarang '$host'.");

            return self::FAILURE;
        }
        foreach ($groups as $key => $menuIds) {
            [$idGroup, $aksi] = explode(':', $key);
            $n = 0;
            foreach (array_chunk($menuIds, 500) as $chunk) {
                $n += DB::table('ms_group_akses')->where('id_group', $idGroup)->where('aksi', $aksi)->whereIn('id_menu', $chunk)->count();
            }
            $present += $n;
            if ($n) {
                $perRole[$idGroup] = ($perRole[$idGroup] ?? 0) + $n;
            }
        }
        $this->info(($apply ? 'Mode TERAPKAN (rollback)' : 'Mode SIMULASI rollback')." pada database '$db'");
        $this->table(['Role', 'Baris akan dihapus'], collect($perRole)->map(fn ($n, $id) => [$id, $n])->values()->all());
        $this->line("Dicatat di manifest: ".count($manifest['rows']).'; masih ada di database: '.$present);
        if (! $apply) {
            $this->comment('Tambahkan --terapkan untuk menghapus.');

            return self::SUCCESS;
        }
        $deleted = 0;
        DB::transaction(function () use ($groups, &$deleted) {
            foreach ($groups as $key => $menuIds) {
                [$idGroup, $aksi] = explode(':', $key);
                foreach (array_chunk($menuIds, 500) as $chunk) {
                    $deleted += DB::table('ms_group_akses')->where('id_group', $idGroup)->where('aksi', $aksi)->whereIn('id_menu', $chunk)->delete();
                }
            }
        });
        $this->info("Rollback selesai: $deleted baris dihapus.");

        return self::SUCCESS;
    }
}
