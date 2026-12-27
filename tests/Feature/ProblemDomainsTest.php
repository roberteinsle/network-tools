<?php

namespace Tests\Feature;

use App\Enums\CheckStatus;
use App\Filament\Widgets\ProblemDomains;
use App\Models\CheckResult;
use App\Models\CheckRun;
use App\Models\Domain;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProblemDomainsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function domains_are_ranked_by_errors_then_warnings(): void
    {
        $this->actingAs(User::create(['name' => 'Test User', 'email' => 'user@example.com']));

        // Alter Lauf mit vielen Fehlern zählt nicht – nur der letzte Lauf.
        $old = $this->domainWith('a-old-errors.example', ['error', 'error', 'error'], CheckStatus::Warning);
        $this->runWith($old, ['warning']);

        $this->domainWith('b-one-error.example', ['error', 'warning'], CheckStatus::Error);
        $this->domainWith('c-two-errors.example', ['error', 'error'], CheckStatus::Error);
        $this->domainWith('d-three-warnings.example', ['warning', 'warning', 'warning'], CheckStatus::Warning);
        $this->domainWith('e-ok.example', ['ok'], CheckStatus::Ok);

        $order = ['c-two-errors.example', 'b-one-error.example', 'd-three-warnings.example', 'a-old-errors.example'];

        Livewire::test(ProblemDomains::class)
            ->assertCanSeeTableRecords(
                Domain::query()->whereIn('name', $order)->get()
                    ->sortBy(fn (Domain $d) => array_search($d->name, $order))->values(),
                inOrder: true,
            )
            ->assertCanNotSeeTableRecords(Domain::query()->where('name', 'e-ok.example')->get());
    }

    /** @param  list<string>  $statuses */
    private function domainWith(string $name, array $statuses, CheckStatus $overall): Domain
    {
        $domain = Domain::create(['name' => $name]);
        $this->runWith($domain, $statuses);
        $domain->forceFill(['last_status' => $overall, 'last_checked_at' => now()])->save();

        return $domain;
    }

    /** @param  list<string>  $statuses */
    private function runWith(Domain $domain, array $statuses): void
    {
        $run = CheckRun::create([
            'domain_id' => $domain->id, 'status' => CheckStatus::worst(array_map(CheckStatus::from(...), $statuses)),
            'started_at' => now(), 'finished_at' => now(),
        ]);
        foreach ($statuses as $i => $status) {
            CheckResult::create([
                'check_run_id' => $run->id, 'domain_id' => $domain->id, 'check' => ['spf', 'dmarc', 'mx'][$i],
                'status' => $status, 'summary' => "Befund {$i}", 'fingerprint' => 'x', 'state' => [],
            ]);
        }
    }
}
