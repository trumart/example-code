<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();

            $table->foreignId('transaction_id')->constrained('ledger_transactions')->restrictOnDelete()->comment('Операция');
            $table->foreignId('account_id')->constrained('ledger_accounts')->restrictOnDelete()->comment('Счёт');

            $table->string('direction')->comment('Сторона проводки (debit/credit)');
            $table->bigInteger('amount_minor')->comment('Сумма проводки, копейки (> 0)');
            $table->string('currency_code', 3)->default('RUB')->comment('Валюта');
            $table->bigInteger('balance_after_minor')->comment('Баланс счёта после проводки, копейки');

            // Append-only: только момент создания, без updated_at.
            $table->timestamp('created_at')->nullable()->comment('Момент проводки');

            $table->index(['account_id', 'id']);
            $table->index('transaction_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            // Сумма проводки всегда положительна.
            DB::statement('ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_amount_positive CHECK (amount_minor > 0)');

            // Неизменяемость журнала: запрещаем UPDATE и DELETE строк проводок.
            DB::statement('
                CREATE OR REPLACE FUNCTION ledger_entries_immutable() RETURNS trigger AS $$
                BEGIN
                    RAISE EXCEPTION \'ledger_entries is append-only: % is not allowed\', TG_OP;
                END;
                $$ LANGUAGE plpgsql;
            ');
            DB::statement('CREATE TRIGGER ledger_entries_no_update BEFORE UPDATE ON ledger_entries
                FOR EACH ROW EXECUTE FUNCTION ledger_entries_immutable()');
            DB::statement('CREATE TRIGGER ledger_entries_no_delete BEFORE DELETE ON ledger_entries
                FOR EACH ROW EXECUTE FUNCTION ledger_entries_immutable()');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP TRIGGER IF EXISTS ledger_entries_no_update ON ledger_entries');
            DB::statement('DROP TRIGGER IF EXISTS ledger_entries_no_delete ON ledger_entries');
            DB::statement('DROP FUNCTION IF EXISTS ledger_entries_immutable()');
        }

        Schema::dropIfExists('ledger_entries');
    }
};
