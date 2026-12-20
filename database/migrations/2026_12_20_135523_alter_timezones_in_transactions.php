<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $columns = DB::select("
            SELECT table_name, column_name
            FROM information_schema.columns
            WHERE table_schema = 'public'
            AND data_type = 'timestamp with time zone'
        ");

        DB::transaction(function () use ($columns) {
            foreach ($columns as $c) {
                DB::statement(
                    "ALTER TABLE \"{$c->table_name}\"
                    ALTER COLUMN \"{$c->column_name}\"
                    TYPE timestamp(0) without time zone
                    USING \"{$c->column_name}\" AT TIME ZONE 'UTC'"
                );
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            //
        });
    }
};
