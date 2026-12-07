<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_idempotency_keys', function (Blueprint $table) {
            $table->string('key')->primary()->comment('Ключ идемпотентности');
            $table->string('operation')->comment('Тип операции');
            $table->string('request_hash')->nullable()->comment('Хэш запроса для сверки конфликта');
            $table->string('status')->default('in_progress')->comment('in_progress/done/failed');
            $table->unsignedBigInteger('transaction_id')->nullable()->comment('Проведённая операция');
            $table->json('response')->nullable()->comment('Сохранённый результат для повторного запроса');
            $table->timestamp('created_at')->nullable();
            $table->timestamp('expires_at')->nullable()->comment('Когда запись можно вычистить');

            $table->foreign('transaction_id')->references('id')->on('ledger_transactions')->nullOnDelete();
            $table->index('status');
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_idempotency_keys');
    }
};
