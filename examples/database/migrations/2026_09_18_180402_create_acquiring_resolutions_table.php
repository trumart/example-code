<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Разбор расхождений сверки эквайринга: причина и комментарий к строке
 * «день продаж × подразделение × юрлицо × мерчант».
 *
 * Строка сверки вычисляемая, своего id у неё нет, поэтому ключ разбора
 * собирается из её составляющих (row_key).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('acquiring_resolutions', function (Blueprint $table) {
            $table->id();
            $table->string('row_key', 120)->unique()->comment('Ключ строки сверки: дата|подразделение|юрлицо|мерчант');
            $table->date('sales_date')->comment('День продаж');
            $table->foreignId('store_id')->nullable()->comment('Подразделение строки')->constrained('stores')->nullOnDelete();
            $table->foreignId('organization_id')->nullable()->comment('Юрлицо строки')->constrained('organizations')->nullOnDelete();
            $table->string('merchant', 20)->nullable()->comment('Номер мерчанта эквайринга');
            $table->string('reason', 20)->comment('Код причины: next|refund|cb|hold|kassa|other');
            $table->text('comment')->nullable()->comment('Комментарий для аудита');
            $table->foreignId('user_id')->nullable()->comment('Кто разобрал')->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['sales_date', 'store_id'], 'acquiring_resolutions_period_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('acquiring_resolutions');
    }
};
