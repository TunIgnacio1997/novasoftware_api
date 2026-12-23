<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_almacenes', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id');
            $table->integer('almacen_id');
            $table->unique(['user_id', 'almacen_id']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('almacen_id')->references('clave')->on('almacenes')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_almacenes');
    }
};
