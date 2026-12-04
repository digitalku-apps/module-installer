<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dk_demo_records', function (Blueprint $table) {
            $table->id();
            $table->string('model_type');
            $table->string('model_id', 64);
            $table->timestamp('created_at')->nullable();
            $table->index(['model_type', 'model_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dk_demo_records');
    }
};
