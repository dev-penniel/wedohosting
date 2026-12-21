<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('settings')) {
            $exists = DB::table('settings')->where('key', 'default_currency')->exists();

            if ($exists) {
                DB::table('settings')->where('key', 'default_currency')->update([
                    'value' => 'ZAR',
                    'group' => 'general',
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('settings')->insert([
                    'group' => 'general',
                    'key' => 'default_currency',
                    'value' => 'ZAR',
                    'type' => 'string',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        if (Schema::hasTable('currencies')) {
            $now = now();
            $exists = DB::table('currencies')->where('code', 'ZAR')->exists();

            if ($exists) {
                DB::table('currencies')->where('code', 'ZAR')->update([
                    'name' => 'South African Rand',
                    'symbol' => 'R',
                    'rate' => 1,
                    'is_default' => true,
                    'active' => true,
                    'updated_at' => $now,
                ]);
            } else {
                DB::table('currencies')->insert([
                    'code' => 'ZAR',
                    'name' => 'South African Rand',
                    'symbol' => 'R',
                    'rate' => 1,
                    'is_default' => true,
                    'active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            DB::table('currencies')->where('code', '<>', 'ZAR')->update([
                'is_default' => false,
                'updated_at' => $now,
            ]);
        }

        // Align database-level defaults for existing installations. Historical
        // client, order, invoice and payment currency snapshots are left intact.
        if (Schema::hasTable('clients')) {
            Schema::table('clients', function (Blueprint $table) {
                $table->string('country', 2)->default('ZA')->change();
                $table->string('currency', 3)->default('ZAR')->change();
            });
        }

        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->string('currency', 3)->default('ZAR')->change();
            });
        }

        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->string('currency', 3)->default('ZAR')->change();
            });
        }

        if (Schema::hasTable('payments')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->string('currency', 3)->default('ZAR')->change();
            });
        }

        Cache::forget('wedo.settings');
    }

    public function down(): void
    {
        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('key', 'default_currency')->update([
                'value' => 'NGN',
                'updated_at' => now(),
            ]);
        }

        if (Schema::hasTable('currencies')) {
            DB::table('currencies')->where('code', 'ZAR')->update([
                'is_default' => false,
                'updated_at' => now(),
            ]);

            DB::table('currencies')->where('code', 'NGN')->update([
                'is_default' => true,
                'updated_at' => now(),
            ]);
        }

        if (Schema::hasTable('clients')) {
            Schema::table('clients', function (Blueprint $table) {
                $table->string('country', 2)->default('NG')->change();
                $table->string('currency', 3)->default('NGN')->change();
            });
        }

        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->string('currency', 3)->default('NGN')->change();
            });
        }

        if (Schema::hasTable('invoices')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->string('currency', 3)->default('NGN')->change();
            });
        }

        if (Schema::hasTable('payments')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->string('currency', 3)->default('NGN')->change();
            });
        }

        Cache::forget('wedo.settings');
    }
};
