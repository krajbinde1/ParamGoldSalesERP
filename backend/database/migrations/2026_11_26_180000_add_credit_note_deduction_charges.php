<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('credit_notes', function (Blueprint $table) {
            $table->decimal('total_deduction_charges', 12, 2)->nullable()->after('amount');
            $table->decimal('final_net_amount', 12, 2)->nullable()->after('total_deduction_charges');
        });

        Schema::create('credit_note_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credit_note_id')->constrained('credit_notes')->cascadeOnDelete();
            $table->string('particulars');
            $table->decimal('amount', 12, 2);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_note_charges');

        Schema::table('credit_notes', function (Blueprint $table) {
            $table->dropColumn(['total_deduction_charges', 'final_net_amount']);
        });
    }
};
