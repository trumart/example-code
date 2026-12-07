<?php

namespace Tests\Unit\Filters\PriceType;

use App\Http\Filters\PriceType\PriceTypeFilter;
use App\Models\PriceType\PriceType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PriceTypeFilterTest extends TestCase
{
    use RefreshDatabase;

    // ==================== ID FILTER TESTS ====================

    public function test_id_filter_with_single_value(): void
    {
        $priceType1 = PriceType::factory()->create();
        PriceType::factory()->create();

        $filter = new PriceTypeFilter(['id' => $priceType1->id]);
        $query = PriceType::query();
        $filter->apply($query);

        $results = $query->get();

        $this->assertCount(1, $results);
        $this->assertEquals($priceType1->id, $results->first()->id);
    }

    public function test_id_filter_with_array(): void
    {
        $priceType1 = PriceType::factory()->create();
        $priceType2 = PriceType::factory()->create();
        PriceType::factory()->create();

        $filter = new PriceTypeFilter(['id' => [$priceType1->id, $priceType2->id]]);
        $query = PriceType::query();
        $filter->apply($query);

        $results = $query->get();

        $this->assertCount(2, $results);
        $this->assertTrue($results->contains($priceType1));
        $this->assertTrue($results->contains($priceType2));
    }

    // ==================== NAME FILTER TESTS ====================

    public function test_name_filter(): void
    {
        PriceType::factory()->create(['name' => 'Retail']);
        PriceType::factory()->create(['name' => 'Wholesale']);

        $filter = new PriceTypeFilter(['name' => 'Retail']);
        $query = PriceType::query();
        $filter->apply($query);

        $results = $query->get();

        $this->assertCount(1, $results);
        $this->assertEquals('Retail', $results->first()->name);
    }

    public function test_name_filter_exact_match(): void
    {
        PriceType::factory()->create(['name' => 'Retail']);
        PriceType::factory()->create(['name' => 'Retail Premium']);

        $filter = new PriceTypeFilter(['name' => 'Retail']);
        $query = PriceType::query();
        $filter->apply($query);

        $results = $query->get();

        // Should be exact match
        $this->assertCount(1, $results);
        $this->assertEquals('Retail', $results->first()->name);
    }

    // ==================== SEARCH FILTER TESTS ====================

    public function test_search_filter(): void
    {
        PriceType::factory()->create(['name' => 'Retail Price']);
        PriceType::factory()->create(['name' => 'Wholesale Price']);

        $filter = new PriceTypeFilter(['search' => 'Retail']);
        $query = PriceType::query();
        $filter->apply($query);

        $results = $query->get();

        $this->assertCount(1, $results);
        $this->assertStringContainsString('Retail', $results->first()->name);
    }

    public function test_search_filter_partial_match(): void
    {
        PriceType::factory()->create(['name' => 'Retail Price']);
        PriceType::factory()->create(['name' => 'Retail VIP']);
        PriceType::factory()->create(['name' => 'Wholesale']);

        $filter = new PriceTypeFilter(['search' => 'Retail']);
        $query = PriceType::query();
        $filter->apply($query);

        $results = $query->get();

        $this->assertCount(2, $results);
    }

    public function test_search_filter_case_insensitive(): void
    {
        PriceType::factory()->create(['name' => 'RETAIL']);
        PriceType::factory()->create(['name' => 'wholesale']);

        $filter = new PriceTypeFilter(['search' => 'retail']);
        $query = PriceType::query();
        $filter->apply($query);

        $results = $query->get();

        $this->assertCount(1, $results);
    }

    // ==================== COMBINED FILTERS TESTS ====================

    public function test_combined_filters(): void
    {
        PriceType::factory()->create(['name' => 'Retail Standard']);
        $matchingPriceType = PriceType::factory()->create(['name' => 'Retail']);
        PriceType::factory()->create(['name' => 'Wholesale']);

        $filter = new PriceTypeFilter([
            'name' => 'Retail',
        ]);
        $query = PriceType::query();
        $filter->apply($query);

        $results = $query->get();

        $this->assertCount(1, $results);
        $this->assertEquals($matchingPriceType->id, $results->first()->id);
    }

    // ==================== EDGE CASES ====================

    public function test_filter_with_empty_filters_returns_all(): void
    {
        PriceType::factory()->count(3)->create();

        $filter = new PriceTypeFilter([]);
        $query = PriceType::query();
        $filter->apply($query);

        $results = $query->get();

        $this->assertCount(3, $results);
    }

    public function test_search_filter_returns_empty_when_no_match(): void
    {
        PriceType::factory()->create(['name' => 'Retail']);

        $filter = new PriceTypeFilter(['search' => 'NonExistentPriceType']);
        $query = PriceType::query();
        $filter->apply($query);

        $results = $query->get();

        $this->assertCount(0, $results);
    }
}
