<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\JobExpense;
use App\Models\User;
use App\Models\WorkJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class JobExpenseTest extends TestCase
{
    use RefreshDatabase;

    public function test_receipts_are_private_and_returned_expenses_can_be_corrected(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create(['is_active' => true]);
        $other = User::factory()->create(['is_active' => true]);
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $client = Client::create(['name' => 'Example company']);
        $job = WorkJob::create(['client_id' => $client->id, 'job_number' => 'EX-1', 'name' => 'Example job']);
        $fields = ['expense_date' => '2026-01-03', 'description' => 'Parking receipt', 'cost_amount' => '15.50',
            'is_billable' => '1', 'billable_amount' => '20.00'];
        $this->actingAs($staff)->post(route('jobs.expenses.store', $job), $fields + [
            'receipt' => UploadedFile::fake()->createWithContent('receipt.pdf', "%PDF-1.4\n"),
        ])->assertRedirect(route('jobs.expenses.index', $job));
        $expense = JobExpense::sole();
        Storage::disk('local')->assertExists($expense->receipt_path);

        $this->get(route('jobs.expenses.index', $job))->assertOk()->assertSee('Parking receipt');
        $this->get(route('jobs.expenses.receipt', [$job, $expense]))->assertOk();
        $this->post(route('jobs.expenses.review', [$job, $expense]), ['decision' => 'approved'])->assertForbidden();
        $this->actingAs($other)->get(route('jobs.expenses.index', $job))->assertOk()->assertDontSee('Parking receipt');
        $this->get(route('jobs.expenses.receipt', [$job, $expense]))->assertNotFound();

        $this->actingAs($manager)->post(route('jobs.expenses.review', [$job, $expense]), [
            'decision' => 'returned', 'review_note' => 'Check charge-out.',
        ])->assertRedirect();
        $this->actingAs($staff)->put(route('jobs.expenses.resubmit', [$job, $expense]), array_replace($fields, [
            'is_billable' => '0',
        ]))->assertRedirect();
        $this->assertSame('0.00', $expense->fresh()->billable_amount);
        $this->actingAs($manager)->post(route('jobs.expenses.review', [$job, $expense]), ['decision' => 'approved'])->assertRedirect();
        $this->assertSame('approved', $expense->fresh()->status);
    }
}
