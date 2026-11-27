<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('usuarios', 'dni')) {
            return;
        }

        Schema::table('usuarios', function (Blueprint $table): void {
            $table->string('dni', 8)->nullable()->unique();
        });

        DB::table('usuarios')
            ->orderBy('id')
            ->chunkById(500, function ($usuarios): void {
                foreach ($usuarios as $usuario) {
                    DB::table('usuarios')
                        ->where('id', $usuario->id)
                        ->update(['dni' => sprintf('%08d', 90000000 + $usuario->id)]);
                }
            });

        Schema::table('usuarios', function (Blueprint $table): void {
            $table->string('dni', 8)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('usuarios', 'dni')) {
            return;
        }

        Schema::table('usuarios', function (Blueprint $table): void {
            $table->dropUnique(['dni']);
            $table->dropColumn('dni');
        });
    }
};
