<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Accessori del contratto: da una sola coppia descrizione + importo a un elenco di righe.
 * - sales.accessory_items: righe [{description, cents}] nell'ordine inserito;
 * - sales.accessories_cents resta come somma delle righe (usata dai totali);
 * - la vecchia coppia esistente diventa la prima riga, poi accessories_description sparisce.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->json('accessory_items')->nullable()->after('final_price_cents');
        });

        DB::table('sales')
            ->where(fn ($q) => $q->whereNotNull('accessories_cents')->orWhere('accessories_description', '<>', ''))
            ->orderBy('id')
            ->chunkById(200, function ($rows) {
                foreach ($rows as $row) {
                    $description = trim((string) $row->accessories_description);
                    if ($description === '' && $row->accessories_cents === null) {
                        continue;
                    }
                    DB::table('sales')->where('id', $row->id)->update([
                        'accessory_items' => json_encode([[
                            'description' => $description !== '' ? $description : null,
                            'cents' => $row->accessories_cents !== null ? (int) $row->accessories_cents : null,
                        ]]),
                    ]);
                }
            });

        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn('accessories_description');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->string('accessories_description')->nullable()->after('final_price_cents');
        });

        DB::table('sales')->whereNotNull('accessory_items')->orderBy('id')->chunkById(200, function ($rows) {
            foreach ($rows as $row) {
                $items = json_decode((string) $row->accessory_items, true) ?: [];
                $description = implode(', ', array_filter(array_map(fn ($i) => $i['description'] ?? null, $items)));
                DB::table('sales')->where('id', $row->id)->update([
                    'accessories_description' => $description !== '' ? mb_substr($description, 0, 255) : null,
                ]);
            }
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn('accessory_items');
        });
    }
};
