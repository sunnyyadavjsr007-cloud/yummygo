<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Jetstream\Http\Livewire\CreateTeamForm;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Stale Jetstream-starter-kit scaffolding: this product does not use
 * Jetstream's team feature (no team switcher/invite UI, no product code
 * reads currentTeam for anything). Left failing rather than deleted so the
 * decision to actually drop team support (or wire it up) stays a deliberate
 * call, not a silent one - see F22 in project-review/FINDINGS.md.
 */
class CreateTeamTest extends TestCase
{
    use RefreshDatabase;

    public function test_teams_can_be_created(): void
    {
        $this->actingAs($user = User::factory()->withPersonalTeam()->create());

        Livewire::test(CreateTeamForm::class)
            ->set(['state' => ['name' => 'Test Team']])
            ->call('createTeam');

        $this->assertCount(2, $user->fresh()->ownedTeams);
        $this->assertEquals('Test Team', $user->fresh()->ownedTeams()->latest('id')->first()->name);
    }
}
