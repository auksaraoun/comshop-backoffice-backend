<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('filter_attrs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('filter_group_id')->index()->constrained('filter_groups')->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();

            $table->unique(['filter_group_id', 'name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('filter_attrs');
    }
};
