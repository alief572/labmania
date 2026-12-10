<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class Coa
{
    public static function query(): Builder
    {
        return DB::connection(config('labmania.coa_connection'))->table('coa_master')->where('level', '5');
    }

    /**
     * Pencarian COA level 5 untuk pilihan di form: semua akun, disaring bila ada kata kunci. Tiap kata harus cocok (nomor diawali kata itu atau nama memuatnya).
     *
     * @return list<array{no:string,label:string}>
     */
    public static function search(string $q): array
    {
        $query = self::query();
        foreach (preg_split('/\\s+/', trim($q), -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $query->where(fn ($z) => $z->where('no_perkiraan', 'like', $term.'%')->orWhere('nama', 'like', '%'.$term.'%'));
        }

        return $query->orderBy('no_perkiraan')->get(['no_perkiraan', 'nama'])->map(fn ($c) => ['no' => $c->no_perkiraan, 'label' => $c->no_perkiraan.' - '.$c->nama])->all();
    }
}
