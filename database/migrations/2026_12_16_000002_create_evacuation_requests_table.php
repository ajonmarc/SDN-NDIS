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
        Schema::create('evacuation_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference_code', 32)->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('evacuation_center_id')->constrained('evacuation_centers')->cascadeOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('request_type', 20)->default('Free'); // Free | Paid
            $table->integer('evacuee_count')->default(1);
            $table->string('contact_number', 50);
            $table->dateTime('check_in_date')->nullable();
            $table->text('special_needs')->nullable();
            $table->decimal('unit_fee', 10, 2)->default(0.00);
            $table->decimal('total_amount', 10, 2)->default(0.00);
            $table->string('payment_method', 50)->nullable(); // Cash | GCash | Maya | Bank Transfer
            $table->string('payment_reference', 100)->nullable();
            $table->string('payment_proof', 255)->nullable();
            $table->string('payment_status', 30)->default('Not Required'); // Not Required | Unpaid | Pending Verification | Verified | Refunded
            $table->string('status', 30)->default('Pending'); // Pending | Approved | Rejected | Cancelled | Completed
            $table->text('admin_remarks')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('evacuation_requests');
    }
};
