<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheme_permission_settings', function (Blueprint $table) {
            $table->id();
            $table->uuid('group_id')->nullable();
            $table->unsignedBigInteger('scheme_id');
            $table->unsignedBigInteger('permission_id');
            $table->smallInteger('is_restricted')->default(1); // 1 = Blocked, 0 = Selective Unlock

            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('district_id')->nullable();
            $table->unsignedBigInteger('subdivision_id')->nullable();
            $table->smallInteger('rural_urban')->nullable(); // 1 = Urban, 2 = Rural
            $table->unsignedBigInteger('block_id')->nullable();
            $table->unsignedBigInteger('municipality_id')->nullable();
            $table->unsignedBigInteger('gp_id')->nullable();
            $table->unsignedBigInteger('ward_id')->nullable();

            $table->string('remarks', 500)->nullable();
            $table->dateTime('valid_from')->nullable();
            $table->dateTime('valid_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->foreign('scheme_id')->references('id')->on('schemes')->onDelete('cascade');
            $table->foreign('permission_id')->references('id')->on('permissions')->onDelete('cascade');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');

            $table->index(['scheme_id', 'permission_id', 'is_active'], 'sps_scheme_perm_active_idx');
            $table->index('group_id', 'sps_group_id_idx');
            $table->index('user_id', 'sps_user_idx');
            $table->index('district_id', 'sps_district_idx');
            $table->index('subdivision_id', 'sps_subdivision_idx');
            $table->index('block_id', 'sps_block_idx');
            $table->index('municipality_id', 'sps_municipality_idx');
            $table->index('gp_id', 'sps_gp_idx');
            $table->index('ward_id', 'sps_ward_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheme_permission_settings');
    }
};
