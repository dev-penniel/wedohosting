<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('servers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('hostname');
            $table->unsignedInteger('port')->default(2087);
            $table->string('username');
            $table->text('api_token');
            $table->boolean('use_ssl')->default(true);
            $table->boolean('active')->default(true);
            $table->unsignedInteger('max_accounts')->nullable();
            $table->string('status')->default('unknown');
            $table->timestamp('last_checked_at')->nullable();
            $table->string('nameserver1')->nullable();
            $table->string('nameserver2')->nullable();
            $table->string('nameserver3')->nullable();
            $table->string('nameserver4')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('servers');
    }
};
