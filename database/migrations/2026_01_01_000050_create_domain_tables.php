<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registrars', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('driver')->default('sandbox');
            $table->string('username')->nullable();
            $table->text('api_key')->nullable();
            $table->text('api_secret')->nullable();
            $table->boolean('sandbox')->default(true);
            $table->boolean('active')->default(true);
            $table->decimal('default_margin', 8, 2)->default(20);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('tld_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registrar_id')->nullable()->constrained()->nullOnDelete();
            $table->string('tld');
            $table->decimal('register_price', 12, 2)->default(0);
            $table->decimal('renew_price', 12, 2)->default(0);
            $table->decimal('transfer_price', 12, 2)->default(0);
            $table->decimal('margin_percent', 8, 2)->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('registrar_id')->nullable()->constrained()->nullOnDelete();
            $table->string('domain')->unique();
            $table->string('tld');
            $table->string('status')->default('pending');
            $table->date('registration_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->boolean('auto_renew')->default(true);
            $table->boolean('privacy')->default(false);
            $table->boolean('locked')->default(true);
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('transfer_secret')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('domains');
        Schema::dropIfExists('tld_prices');
        Schema::dropIfExists('registrars');
    }
};
