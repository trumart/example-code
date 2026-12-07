<?php

namespace Tests\Feature\Api\Finance;

use App\Models\Finance\AcquiringMatch;
use App\Models\Finance\AcquiringResolution;
use App\Models\FinanceSettings\FinanceSettings;
use App\Models\Organization\Organization;
use App\Models\Store\Store;
use App\Models\User\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Действия на экране сверки эквайринга: разбор расхождений, ручное сопоставление
 * и правила привязки мерчанта к магазину. Доступ — по праву finance.edit.
 */
class AcquiringReconciliationActionsApiTest extends TestCase
{
    use RefreshDatabase;

    protected bool $grantAllPermissions = false;

    private User $editor;

    private User $viewer;

    private Store $store;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['finance.view', 'finance.edit', 'bypass_store_restrictions'] as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $this->editor = User::factory()->create();
        $this->editor->givePermissionTo('finance.view', 'finance.edit', 'bypass_store_restrictions');

        $this->viewer = User::factory()->create();
        $this->viewer->givePermissionTo('finance.view');

        $this->store = Store::factory()->create(['title' => 'Магазин А']);
        $this->organization = Organization::factory()->create();
    }

    /**
     * @return array<string, mixed>
     */
    private function row(): array
    {
        return [
            'date' => '2026-09-10',
            'store_id' => $this->store->id,
            'organization_id' => $this->organization->id,
            'merchant' => null,
        ];
    }

    public function test_resolution_is_saved_with_author(): void
    {
        Sanctum::actingAs($this->editor, ['*']);

        $this->postJson('/api/finances/acquiring-reconciliation/resolutions', [
            'rows' => [$this->row()],
            'reason' => 'next',
            'comment' => 'Банк обещал реестр завтра',
        ])->assertOk();

        $resolution = AcquiringResolution::query()->firstOrFail();

        $this->assertSame('next', $resolution->reason);
        $this->assertSame('Банк обещал реестр завтра', $resolution->comment);
        $this->assertSame($this->editor->id, $resolution->user_id);
        $this->assertSame($this->store->id, $resolution->store_id);
    }

    public function test_repeated_resolution_rewrites_the_same_row(): void
    {
        Sanctum::actingAs($this->editor, ['*']);

        $payload = ['rows' => [$this->row()], 'reason' => 'next', 'comment' => 'первая версия'];
        $this->postJson('/api/finances/acquiring-reconciliation/resolutions', $payload)->assertOk();
        $this->postJson('/api/finances/acquiring-reconciliation/resolutions', [
            ...$payload,
            'reason' => 'cb',
            'comment' => 'вторая версия',
        ])->assertOk();

        $this->assertDatabaseCount('acquiring_resolutions', 1);
        $this->assertSame('cb', AcquiringResolution::query()->firstOrFail()->reason);
    }

    public function test_resolution_with_other_reason_requires_comment(): void
    {
        Sanctum::actingAs($this->editor, ['*']);

        $this->postJson('/api/finances/acquiring-reconciliation/resolutions', [
            'rows' => [$this->row()],
            'reason' => 'other',
            'comment' => '',
        ])->assertUnprocessable();

        $this->assertDatabaseCount('acquiring_resolutions', 0);
    }

    public function test_unknown_reason_is_rejected(): void
    {
        Sanctum::actingAs($this->editor, ['*']);

        $this->postJson('/api/finances/acquiring-reconciliation/resolutions', [
            'rows' => [$this->row()],
            'reason' => 'что-то своё',
        ])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
    }

    public function test_resolution_can_be_removed(): void
    {
        Sanctum::actingAs($this->editor, ['*']);

        $this->postJson('/api/finances/acquiring-reconciliation/resolutions', [
            'rows' => [$this->row()],
            'reason' => 'next',
        ])->assertOk();

        $this->deleteJson('/api/finances/acquiring-reconciliation/resolutions', ['rows' => [$this->row()]])->assertOk();

        $this->assertDatabaseCount('acquiring_resolutions', 0);
    }

    public function test_resolution_requires_finance_edit(): void
    {
        Sanctum::actingAs($this->viewer, ['*']);

        $this->postJson('/api/finances/acquiring-reconciliation/resolutions', [
            'rows' => [$this->row()],
            'reason' => 'next',
        ])->assertForbidden();
    }

    public function test_match_requires_both_sides(): void
    {
        Sanctum::actingAs($this->editor, ['*']);

        $this->postJson('/api/finances/acquiring-reconciliation/matches', [
            'row' => $this->row(),
            'payment_ids' => [],
            'finance_ids' => [],
        ])->assertUnprocessable();

        $this->assertDatabaseCount('acquiring_matches', 0);
    }

    public function test_rule_links_merchant_to_store(): void
    {
        Sanctum::actingAs($this->editor, ['*']);

        $this->postJson('/api/finances/acquiring-reconciliation/rules', [
            'merchant' => '900000000001',
            'store_id' => $this->store->id,
            'organization_id' => $this->organization->id,
        ])->assertOk();

        $rule = FinanceSettings::query()->firstOrFail();

        $this->assertSame('900000000001', $rule->match_text);
        $this->assertSame($this->store->id, $rule->store_id);
        $this->assertTrue($rule->is_active);
    }

    public function test_rule_merchant_must_be_digits(): void
    {
        Sanctum::actingAs($this->editor, ['*']);

        $this->postJson('/api/finances/acquiring-reconciliation/rules', [
            'merchant' => '43100',
            'store_id' => $this->store->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['merchant']);
    }

    public function test_rule_can_be_deleted(): void
    {
        Sanctum::actingAs($this->editor, ['*']);

        $this->postJson('/api/finances/acquiring-reconciliation/rules', [
            'merchant' => '900000000001',
            'store_id' => $this->store->id,
        ])->assertOk();

        $rule = FinanceSettings::query()->firstOrFail();

        $this->deleteJson("/api/finances/acquiring-reconciliation/rules/{$rule->id}")->assertOk();

        $this->assertSoftDeleted('finances_settings', ['id' => $rule->id]);
    }

    public function test_rules_overview_lists_rules_and_unlinked_merchants(): void
    {
        Sanctum::actingAs($this->editor, ['*']);

        $this->postJson('/api/finances/acquiring-reconciliation/rules', [
            'merchant' => '900000000001',
            'store_id' => $this->store->id,
        ])->assertOk();

        $this->getJson('/api/finances/acquiring-reconciliation/rules?date_from=2026-09-01&date_to=2026-09-18')
            ->assertOk()
            ->assertJsonPath('data.rules.0.merchant', '900000000001')
            ->assertJsonPath('data.rules.0.store_id', $this->store->id);
    }

    public function test_match_is_stored_for_row(): void
    {
        Sanctum::actingAs($this->editor, ['*']);

        AcquiringMatch::query()->create([
            'row_key' => '2026-09-10|'.$this->store->id.'|'.$this->organization->id.'|',
            'sales_date' => '2026-09-10',
            'payment_ids' => [1],
            'finance_ids' => [2],
            'user_id' => $this->editor->id,
        ]);

        $this->deleteJson('/api/finances/acquiring-reconciliation/matches', ['row' => $this->row()])->assertOk();

        $this->assertDatabaseCount('acquiring_matches', 0);
    }
}
