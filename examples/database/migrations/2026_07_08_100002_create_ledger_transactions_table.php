<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->comment('UUID операции');

            $table->string('idempotency_key')->nullable()->unique()->comment('Ключ идемпотентности');

            $table->string('type')->comment('Тип операции (LedgerTransactionType)');
            $table->string('status')->default('pending')->comment('Статус (LedgerTransactionStatus)');
            $table->string('currency_code', 3)->default('RUB')->comment('Валюта операции (единая для всех проводок)');

            // Источник операции: order / payment / product_return (morph).
            $table->string('source_type')->nullable()->comment('Тип источника');
            $table->unsignedBigInteger('source_id')->nullable()->comment('ID источника');

            // Сторнируемая операция (сторно возможно только один раз → unique).
            $table->unsignedBigInteger('reversed_transaction_id')->nullable()->unique()->comment('ID сторнируемой операции');
            // Родительская операция (capture/release ссылаются на hold).
            $table->unsignedBigInteger('parent_transaction_id')->nullable()->comment('ID родительской операции (hold)');

            $table->timestamp('expires_at')->nullable()->comment('Срок жизни резерва (для hold)');

            $table->foreignId('initiated_by')->nullable()->constrained('users')->nullOnDelete()->comment('Инициатор');
            $table->string('actor_type')->default('system')->comment('Тип инициатора (user/system/job)');

            $table->text('description')->nullable()->comment('Описание');
            $table->json('meta')->nullable()->comment('Доп. данные');

            $table->timestamps();

            $table->foreign('reversed_transaction_id')->references('id')->on('ledger_transactions')->nullOnDelete();
            $table->foreign('parent_transaction_id')->references('id')->on('ledger_transactions')->nullOnDelete();

            $table->index('uuid');
            $table->index('type');
            $table->index('status');
            $table->index(['source_type', 'source_id']);
            $table->index('parent_transaction_id');
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_transactions');
    }
};
