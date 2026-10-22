<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Images on a request, kept apart from its body. The file lives on a
     * private disk (`filesystems.request_images.disk`) as WebP; the row holds
     * where and how big. The cascade is a backstop: deleting a request through
     * the model removes the files too.
     */
    public function up(): void
    {
        Schema::create('submission_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->unsignedInteger('size');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submission_images');
    }
};
