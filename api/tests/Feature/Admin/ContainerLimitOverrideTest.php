<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\Workspace;
use Tests\TestCase;

/** An admin gives one account its own container count, over (or under) its plan's. */
class ContainerLimitOverrideTest extends TestCase
{
    /** @return array{0: User, 1: Workspace} a customer on Free (one container) who already has that container */
    private function customerAtThePlanLimit(): array
    {
        [$user, $workspace] = $this->userWithWorkspace();
        $this->makeContainer($workspace, 'global', 'free');

        return [$user, $workspace->fresh()];
    }

    private function add(User $user, Workspace $workspace)
    {
        return $this->actingAs($user)->postJson("/api/v1/workspaces/{$workspace->id}/containers", ['name' => 'One more']);
    }

    public function test_an_admin_raises_one_accounts_container_count(): void
    {
        [$user, $workspace] = $this->customerAtThePlanLimit();
        $this->add($user, $workspace)->assertUnprocessable()->assertJsonPath('code', 'container_limit')
            ->assertJsonPath('message', 'Your Free plan includes 1 container. Upgrade your plan to add more.');

        $this->actingAs($this->platformAdmin())
            ->putJson("/api/v1/admin/customers/{$workspace->id}/limits", ['container_limit' => 3])->assertOk()
            ->assertJsonPath('data.plan.limits.containers', 3)
            ->assertJsonPath('data.plan.limits.plan_containers', 1)
            ->assertJsonPath('data.plan.container_limit_override', 3)
            ->assertJsonPath('data.plan.request_limit_override', null);
        $log = AuditLog::where('action', 'workspace.limits_changed')->sole();
        $this->assertSame([['containers' => null], ['containers' => 3]], [$log->properties['before'], $log->properties['after']]);

        $this->add($user, $workspace)->assertCreated();
        $this->add($user, $workspace)->assertCreated();
        $this->add($user, $workspace)->assertUnprocessable()->assertJsonPath('code', 'container_limit')
            ->assertJsonPath('message', 'Your account includes 3 containers. Contact support to add more.');
        $this->getJson("/api/v1/workspaces/{$workspace->id}/plan")->assertOk()
            ->assertJsonPath('limits.containers', 3)->assertJsonPath('limits.custom_containers', true);
    }

    public function test_the_count_applies_to_that_account_only_and_survives_a_plan_change(): void
    {
        [$user, $workspace] = $this->customerAtThePlanLimit();
        [$other, $otherWorkspace] = $this->userWithWorkspace('Eve');
        $this->makeContainer($otherWorkspace, 'global', 'free');
        $workspace->forceFill(['container_limit_override' => 4])->save();

        $this->add($other, $otherWorkspace)->assertUnprocessable();

        $this->makeContainer($workspace, 'global', 'pro');
        $this->assertSame(4, $workspace->fresh()->containerLimit(), 'Pro includes 2; the admin count still stands');
    }

    public function test_clearing_the_count_puts_the_plans_back_and_removes_nothing(): void
    {
        [$user, $workspace] = $this->customerAtThePlanLimit();
        $workspace->forceFill(['container_limit_override' => 3, 'request_limit_override' => 50_000])->save();
        $this->add($user, $workspace)->assertCreated();

        $this->actingAs($this->platformAdmin())
            ->putJson("/api/v1/admin/customers/{$workspace->id}/limits", ['container_limit' => null])->assertOk()
            ->assertJsonPath('data.plan.limits.containers', 1)
            ->assertJsonPath('data.plan.container_limit_override', null)
            ->assertJsonPath('data.plan.request_limit_override', 50_000);

        $this->assertSame(2, $workspace->containers()->count());
        $this->add($user, $workspace)->assertUnprocessable();
    }

    public function test_both_limits_can_change_in_one_request_and_an_unchanged_one_is_not_logged(): void
    {
        [, $workspace] = $this->customerAtThePlanLimit();
        $workspace->forceFill(['request_limit_override' => 50_000])->save();

        $this->actingAs($this->platformAdmin())
            ->putJson("/api/v1/admin/customers/{$workspace->id}/limits", ['request_limit' => 50_000, 'container_limit' => 2])->assertOk()
            ->assertJsonPath('data.plan.limits.requests', 50_000)->assertJsonPath('data.plan.limits.containers', 2);

        $this->assertSame(['containers' => 2], AuditLog::where('action', 'workspace.limits_changed')->sole()->properties['after']);
    }

    public function test_the_count_must_be_a_whole_number_from_1_to_1000(): void
    {
        [, $workspace] = $this->customerAtThePlanLimit();
        $this->actingAs($this->platformAdmin());

        foreach ([0, -1, 1001, 'many', 1.5] as $bad) {
            $this->putJson("/api/v1/admin/customers/{$workspace->id}/limits", ['container_limit' => $bad])
                ->assertUnprocessable()->assertJsonValidationErrors('container_limit');
        }
        $this->putJson("/api/v1/admin/customers/{$workspace->id}/limits", [])->assertUnprocessable();
        $this->assertNull($workspace->fresh()->container_limit_override);
    }

    public function test_a_customer_cannot_set_their_own_count(): void
    {
        [$user, $workspace] = $this->customerAtThePlanLimit();

        $this->actingAs($user)->putJson("/api/v1/admin/customers/{$workspace->id}/limits", ['container_limit' => 50])->assertForbidden();
        $this->assertNull($workspace->fresh()->container_limit_override);
    }
}
