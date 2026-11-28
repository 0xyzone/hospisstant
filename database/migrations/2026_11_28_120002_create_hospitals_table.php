<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hospitals', function (Blueprint $table): void {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('name');
            $table->string('short_name', 60)->nullable();
            $table->string('code', 40)->unique();
            $table->string('type', 30)->default('government')->index(); // government, private, teaching, other
            $table->string('address')->nullable();
            $table->string('district', 80)->nullable()->index();
            $table->string('province', 80)->nullable()->index();
            $table->string('phone', 60)->nullable();
            $table->string('email')->nullable();
            $table->string('website')->nullable();
            $table->json('ocr_profile')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hospitals');
    }
};
