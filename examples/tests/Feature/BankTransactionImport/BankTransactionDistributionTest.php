<?php

namespace Tests\Feature\BankTransactionImport;

use App\Models\Finance\Finance;
use App\Models\FinanceCat\FinanceCat;
use App\Models\FinanceSettings\FinanceSettings;
use App\Models\Organization\OrganizationBankAccount;
use App\Models\Store\Store;
use App\Repositories\Finance\FinanceRepository;
use App\Services\BankTransactionImport\BankTransactionImportService;
use App\Services\FinanceSettings\FinanceRulesApplyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BankTransactionDistributionTest extends TestCase
{
    use RefreshDatabase;

    private FinanceCat $bankCategory;

    private FinanceCat $category;

    private OrganizationBankAccount $account;

    private Store $store;

    private FinanceSettings $rule;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(\App\Models\User\User::factory()->create());
        $this->bankCategory = FinanceCat::factory()->create();
        $this->category = FinanceCat::factory()->create();
        config(['system.finance_cats.bank_import' => $this->bankCategory->id]);
        $this->account = OrganizationBankAccount::factory()->create(['api_config' => ['match_by_inn' => false]]);
        $this->store = Store::factory()->create();
        $this->rule = FinanceSettings::factory()->matchingText('distribution-test')->forStore($this->store)
            ->create(['finance_cat_id' => $this->category->id, 'entity_type' => 'store', 'entity_id' => $this->store->id]);
    }

    private function transaction(array $overrides = []): array
    {
        return array_replace([
            'external_id' => 'distribution-1', 'type' => 'expense', 'amount' => 1500,
            'description' => 'distribution-test', 'date' => '2026-09-10',
            'doc_num' => '123', 'doc_date' => '2026-09-10',
        ], $overrides);
    }

    private function source(): Finance
    {
        return Finance::query()->orderBy('id')->firstOrFail();
    }

    public function test_import_creates_bank_original_and_classified_copy_and_skips_reimport(): void
    {
        $service = app(BankTransactionImportService::class);
        $result = $service->import([$this->transaction()], $this->account);
        $this->assertTrue($result['success'], implode('; ', $result['errors']));
        $this->assertSame(1, $result['imported']);
        $source = $this->source();
        $this->assertSame(2, Finance::query()->count());
        $this->assertSame($this->bankCategory->id, $source->finance_cat_id);
        $this->assertNull($source->report_store_id);
        $this->assertNull($source->entity_type);
        $this->assertTrue($source->is_distributed);
        $copy = $source->distributedTo;
        $this->assertNotNull($copy);
        $this->assertSame($this->category->id, $copy->finance_cat_id);
        $this->assertSame($this->store->id, $copy->report_store_id);
        $this->assertSame('store', $copy->entity_type);
        $this->assertSame($this->rule->id, $copy->finance_setting_id);
        $this->assertSame($source->amount, $copy->amount);
        $this->assertTrue($copy->is_distributed);
        $this->assertSame(1, $service->import([$this->transaction()], $this->account)['skipped']);
        $this->assertSame(0, app(FinanceRulesApplyService::class)->apply([])->data['updated']);
        $this->assertSame(2, Finance::query()->count());
    }

    public function test_analytics_counts_distributed_payment_once(): void
    {
        app(BankTransactionImportService::class)->import([$this->transaction()], $this->account);
        $rows = app(\App\Repositories\Finance\FinanceAnalyticsRepository::class)->getGroupedData(
            \Carbon\Carbon::parse('2026-09-01'), \Carbon\Carbon::parse('2026-09-30'), 'type',
        );
        $this->assertSame(1500.0, (float) $rows->sum('expense'));
        $this->assertSame(1, (int) $rows->sum('operations_count'));
    }

    public function test_unmatched_operation_stays_undistributed_until_a_rule_matches_on_reimport(): void
    {
        $service = app(BankTransactionImportService::class);
        $this->rule->update(['is_active' => false]);
        $service->import([$this->transaction()], $this->account);
        $this->assertSame(1, Finance::query()->count());
        $this->assertFalse($this->source()->is_distributed);
        $this->rule->update(['is_active' => true]);
        $result = $service->import([$this->transaction()], $this->account);
        $this->assertSame(1, $result['updated']);
        $this->assertTrue($this->source()->is_distributed);
        $this->assertSame($this->category->id, $this->source()->distributedTo->finance_cat_id);
        $this->assertSame(2, Finance::query()->count());
    }

    public function test_skip_duplicates_does_not_distribute_an_existing_operation(): void
    {
        $service = app(BankTransactionImportService::class);
        $this->rule->update(['is_active' => false]);
        $service->import([$this->transaction()], $this->account);
        $this->rule->update(['is_active' => true]);
        $result = $service->import([$this->transaction()], $this->account, skipDuplicates: true);
        $this->assertSame(1, $result['skipped']);
        $this->assertFalse($this->source()->is_distributed);
        $this->assertSame(1, Finance::query()->count());
    }

    public function test_changed_bank_external_id_is_deduplicated_by_document(): void
    {
        $service = app(BankTransactionImportService::class);
        $service->import([$this->transaction()], $this->account);
        $result = $service->import([$this->transaction(['external_id' => 'changed-id', 'dedup_by_document' => true])], $this->account);
        $this->assertSame(1, $result['skipped']);
        $this->assertSame(2, Finance::query()->count());
    }

    public function test_copy_failure_rolls_back_bank_original_and_continues_importing_other_rows(): void
    {
        $this->partialMock(FinanceRepository::class)->shouldReceive('distributeClassification')
            ->once()->andThrow(new \RuntimeException('Copy failed'));
        $result = app(BankTransactionImportService::class)->import([
            $this->transaction(), $this->transaction(['external_id' => 'unmatched-2', 'description' => 'Unmatched']),
        ], $this->account);
        $this->assertFalse($result['success']);
        $this->assertSame(1, $result['imported']);
        $this->assertContains('Copy failed', $result['errors']);
        $this->assertSame(1, Finance::query()->count());
        $this->assertSame('unmatched-2', $this->source()->external_id);
    }

    public function test_linking_acquiring_merchant_distributes_existing_bank_operation(): void
    {
        $merchant = '900000000001';
        app(BankTransactionImportService::class)->import([
            $this->transaction(['type' => 'income', 'description' => $merchant]),
        ], $this->account);
        $source = $this->source();
        $this->assertFalse($source->is_distributed);

        $result = app(\App\Services\Finance\AcquiringRulesService::class)
            ->link($merchant, $this->store->id, $this->account->organization_id);

        $this->assertTrue($result->success);
        $this->assertTrue($source->refresh()->is_distributed);
        $this->assertNull($source->report_store_id);
        $this->assertSame($this->store->id, $source->distributedTo->report_store_id);
        $this->assertSame(2, Finance::query()->count());
    }

    public function test_keyword_classification_distributes_without_leaving_original_in_unrouted_list(): void
    {
        $this->rule->update(['is_active' => false]);
        $this->category->update(['title' => 'Реклама и продвижение']);
        $result = app(BankTransactionImportService::class)->import([
            $this->transaction(['description' => 'Оплата за размещение рекламы']),
        ], $this->account);
        $this->assertTrue($result['success'], implode('; ', $result['errors']));
        $this->assertTrue($this->source()->is_distributed);
        $this->assertSame($this->category->id, $this->source()->distributedTo->finance_cat_id);
        $repository = app(\App\Repositories\FinanceSettings\FinanceRuleOperationRepository::class);
        $this->assertCount(0, $repository->unrouted(['date_from' => '2026-09-01', 'date_to' => '2026-09-30']));
        $this->assertSame(0, $repository->totals('2026-09-01', '2026-09-30')['unrouted']);
    }

    public function test_store_only_rule_also_distributes_to_a_linked_operation(): void
    {
        $this->rule->update(['finance_cat_id' => null]);
        $result = app(BankTransactionImportService::class)->import([$this->transaction()], $this->account);
        $this->assertTrue($result['success'], implode('; ', $result['errors']));
        $this->assertTrue($this->source()->is_distributed);
        $this->assertSame($this->store->id, $this->source()->distributedTo->report_store_id);
        $this->assertNull($this->source()->report_store_id);
    }
}
