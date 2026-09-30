<?php

namespace Tests\Feature\Rates;

use App\Enums\Role;
use App\Models\CancellationPolicy;
use App\Models\RatePlan;
use App\Models\RoomType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * FR-2.9 cancellation policies: free until N days before arrival or non-refundable, then a fee.
 */
class CancellationPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_policies_are_created_with_their_rules(): void
    {
        $this->actingAsStaff(Role::Manager);

        $this->post('/admin/cancellation-policies', [
            'name' => 'Flexible', 'refundable' => true, 'free_until_days_before' => 2, 'fee_type' => 'first_night',
        ])->assertRedirect('/admin/cancellation-policies');

        $this->post('/admin/cancellation-policies', [
            'name' => 'Non-refundable', 'refundable' => false, 'free_until_days_before' => 5, 'fee_type' => 'percent', 'fee_percent' => '100',
        ])->assertSessionHasNoErrors();

        $this->post('/admin/cancellation-policies', [
            'name' => 'Fixed fee', 'refundable' => true, 'free_until_days_before' => 0, 'fee_type' => 'fixed', 'fee_amount' => '50000', 'fee_percent' => '99',
        ])->assertSessionHasNoErrors();

        $policies = CancellationPolicy::query()->orderBy('id')->get();
        $this->assertSame([2, null, 0], $policies->pluck('free_until_days_before')->all());
        $this->assertSame([null, '100.0000', null], $policies->pluck('fee_percent')->all());
        $this->assertSame([null, null, '50000.00'], $policies->pluck('fee_amount')->all());

        $this->get('/admin/cancellation-policies')->assertInertia(fn (Assert $page) => $page->component('CancellationPolicies/Index')->has('policies.data', 3));
    }

    public function test_fees_are_validated(): void
    {
        $this->actingAsStaff(Role::Admin);
        $base = ['name' => 'X', 'refundable' => true, 'free_until_days_before' => 2];

        $this->from('/admin/cancellation-policies/create')->post('/admin/cancellation-policies', [...$base, 'fee_type' => 'percent'])->assertSessionHasErrors('fee_percent');
        $this->from('/admin/cancellation-policies/create')->post('/admin/cancellation-policies', [...$base, 'fee_type' => 'percent', 'fee_percent' => '101'])->assertSessionHasErrors('fee_percent');
        $this->from('/admin/cancellation-policies/create')->post('/admin/cancellation-policies', [...$base, 'fee_type' => 'fixed', 'fee_amount' => '-5'])->assertSessionHasErrors('fee_amount');
        $this->from('/admin/cancellation-policies/create')->post('/admin/cancellation-policies', [...$base, 'fee_type' => 'first_night', 'free_until_days_before' => 400])->assertSessionHasErrors('free_until_days_before');
        $this->from('/admin/cancellation-policies/create')->post('/admin/cancellation-policies', [...$base, 'fee_type' => 'refund_all'])->assertSessionHasErrors('fee_type');
    }

    public function test_a_policy_in_use_is_kept(): void
    {
        $admin = $this->actingAsStaff(Role::Admin);
        $policy = CancellationPolicy::factory()->for($admin->hotel)->create();
        $unused = CancellationPolicy::factory()->for($admin->hotel)->create();
        RatePlan::factory()->for(RoomType::factory()->for($admin->hotel))->create(['cancellation_policy_id' => $policy->id]);

        $this->from('/admin/cancellation-policies')->delete("/admin/cancellation-policies/{$policy->id}")->assertSessionHas('error', __('cancellation_policies.errors.in_use'));
        $this->assertModelExists($policy);

        $this->delete("/admin/cancellation-policies/{$unused->id}")->assertRedirect('/admin/cancellation-policies');
        $this->assertModelMissing($unused);
    }

    public function test_other_roles_are_refused(): void
    {
        $this->actingAsStaff(Role::Receptionist);

        $this->get('/admin/cancellation-policies')->assertForbidden();
        $this->post('/admin/cancellation-policies', ['name' => 'X', 'fee_type' => 'first_night'])->assertForbidden();
    }
}
