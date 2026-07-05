<?php

namespace Modules\Core\Tests;

use Filament\Facades\Filament;
use Filament\Schemas\Components\Livewire;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Carbon;
use Modules\Core\Database\Seeders\PermissionsSeeder;
use Modules\Core\Database\Seeders\RolesSeeder;
use Modules\Core\Enums\UserRole;
use Modules\Core\Models\Company;
use Modules\Core\Models\User;
use Spatie\Permission\PermissionRegistrar;

abstract class AbstractCompanyPanelTestCase extends BaseTestCase
{
    use CreatesApplication;
    use RefreshDatabase;

    protected User $user;

    protected $company;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-01-01 00:00:00'));

        /** @var User $user */
        $user = User::factory()->withCompany([
            'search_code' => 'IVPLV2',
            'name'        => 'InvoicePlane Corporation',
            'slug'        => 'invoiceplane-corporation',
        ])->create();
        $this->user = $user;

        /** @var Company $company */
        $company       = Company::query()->where('search_code', 'IVPLV2')->firstOrFail();
        $this->company = $company;

        // Filament resources gate access via canViewAny()/can(), so a user with no
        // role/permissions is aborted 404 on every resource page. Seed roles and grant
        // the company user the ADMIN role: it carries every resource permission (view,
        // create, edit, delete) so resource pages mount and delete actions run, yet it
        // is NOT super_admin, so canAccessTenant() still enforces tenant isolation
        // (only super_admin bypasses that check).
        $this->seed(PermissionsSeeder::class);
        $this->seed(RolesSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->user->assignRole(UserRole::ADMIN->value);

        /*
         * quietly set tenant so it won't wine about user not being set yet.
         */
        Filament::setTenant($this->company, true);

        $currentCompanyId = $this->user->getCurrentCompanyId();
        session(['current_company_id' => $currentCompanyId]);

        $this->withoutExceptionHandling();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow(); // Clear the test time
        parent::tearDown();
    }

    /**
     * Test a Livewire component with the current company session.
     */
    protected function testLivewire($component, $params = [])
    {
        return Livewire::actingAs($this->user)
            ->withSession(['current_company_id' => $this->company->id])
            ->test($component, $params);
    }
}
