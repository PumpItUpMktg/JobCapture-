<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The homeowner a job was done for, as Joby knows them. Name, phone, email and address are encrypted at rest
 * (text columns, Laravel `encrypted` casts); only the display form (first name, last initial, city, state) is
 * ever shown or published.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('site_id')->constrained()->cascadeOnDelete();
            $table->string('joby_customer_id')->nullable();
            $table->text('full_name')->nullable();
            $table->text('phone')->nullable();
            $table->text('email')->nullable();
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('state', 2)->nullable();
            $table->string('display_name')->nullable();
            $table->timestamps();
            $table->unique(['site_id', 'joby_customer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
