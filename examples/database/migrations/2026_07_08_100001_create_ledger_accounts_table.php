<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_accounts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->comment('UUID счёта');

            // Владелец счёта: user / company (morph). NULL — системный счёт.
            $table->string('owner_type')->nullable()->comment('Тип владельца (user/company), NULL — системный');
            $table->unsignedBigInteger('owner_id')->nullable()->comment('ID владельца');

            $table->string('kind')->comment('Тип счёта (LedgerAccountKind)');
            $table->string('currency_code', 3)->default('RUB')->comment('Валюта счёта');

            // Деньги — целочисленные минорные единицы (копейки). balance = Σcredit − Σdebit.
            $table->bigInteger('balance_minor')->default(0)->comment('Баланс в копейках');
            $table->bigInteger('credit_limit_minor')->default(0)->comment('Кредитный лимит (овердрафт), копейки');
            $table->bigInteger('max_balance_minor')->nullable()->comment('Лимит максимального баланса, копейки');

            $table->boolean('is_system')->default(false)->comment('Системный счёт');
            $table->string('status')->default('active')->comment('Статус (LedgerAccountStatus)');

            $table->timestamps();

            $table->index('uuid');
            $table->index(['owner_type', 'owner_id']);
            $table->index('kind');
            $table->index('status');
        });

        // Один счёт на (владелец, тип, валюта). Для системных счетов owner_* = NULL,
        // поэтому нужен NULLS NOT DISTINCT (PostgreSQL 15+), иначе несколько NULL пройдут.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX ledger_accounts_owner_kind_currency_unique
                ON ledger_accounts (owner_type, owner_id, kind, currency_code) NULLS NOT DISTINCT');
        } else {
            Schema::table('ledger_accounts', function (Blueprint $table) {
                $table->unique(['owner_type', 'owner_id', 'kind', 'currency_code'], 'ledger_accounts_owner_kind_currency_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_accounts');
    }
};
