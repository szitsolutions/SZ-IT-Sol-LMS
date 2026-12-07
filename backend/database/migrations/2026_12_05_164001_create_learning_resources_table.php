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
        Schema::create('learning_resources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->enum('resource_type', ['video', 'document', 'link', 'presentation', 'other'])->default('link');
            $table->text('drive_url');
            $table->enum('visibility', ['batch', 'course'])->default('batch');
            $table->enum('publication_status', ['draft', 'published', 'archived'])->default('draft');
            $table->timestamps();
            $table->index(['batch_id', 'publication_status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('learning_resources');
    }
};
