<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * How many vacation and sick days each person gets in a year, set on
 * Management → Time off. What they have taken comes from their timesheets.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('time_off_allowances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->decimal('vacation_days', 5, 2)->nullable();
            $table->decimal('sick_days', 5, 2)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('time_off_allowances');
    }
};
