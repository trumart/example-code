<?php

namespace Tests\Unit\Jobs;

use App\Jobs\BankStatementExcelImportJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Tests\TestCase;

class BankStatementExcelImportJobTest extends TestCase
{
    public function test_implements_should_queue(): void
    {
        $job = new BankStatementExcelImportJob(1, '/tmp/test.xlsx');

        $this->assertInstanceOf(ShouldQueue::class, $job);
    }

    public function test_constructor_sets_properties(): void
    {
        $job = new BankStatementExcelImportJob(5, '/tmp/bank.xlsx', 'tinkoff', 42);

        $this->assertSame(5, $job->accountId);
        $this->assertSame('/tmp/bank.xlsx', $job->filePath);
        $this->assertSame('tinkoff', $job->presetName);
        $this->assertSame(42, $job->userId);
    }

    public function test_constructor_defaults(): void
    {
        $job = new BankStatementExcelImportJob(1, '/tmp/test.xlsx');

        $this->assertNull($job->presetName);
        $this->assertNull($job->userId);
    }

    public function test_has_correct_timeout(): void
    {
        $this->assertSame(600, (new BankStatementExcelImportJob(1, '/tmp/f.xlsx'))->timeout);
    }

    public function test_has_correct_tries(): void
    {
        $this->assertSame(3, (new BankStatementExcelImportJob(1, '/tmp/f.xlsx'))->tries);
    }
}
