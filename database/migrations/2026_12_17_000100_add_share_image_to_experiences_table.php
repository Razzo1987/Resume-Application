<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Image of an experience used only when its detail page is shared (og:image); without it the organization logo is used
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('experiences', function (Blueprint $table) {
            $table->string('image')->nullable()->after('details')->comment('Sharing image (og:image) of the detail page');
            $table->json('image_alt')->nullable()->after('image')->comment('(T)');
        });
    }

    public function down(): void
    {
        Schema::table('experiences', function (Blueprint $table) {
            $table->dropColumn(['image', 'image_alt']);
        });
    }
};
