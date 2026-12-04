<?php

namespace Database\Seeders;

use App\Enums\ConsentStatus;
use App\Enums\JobStatus;
use App\Enums\MediaTag;
use App\Enums\PublishSurfaceKind;
use App\Models\Account;
use App\Models\Customer;
use App\Models\Job;
use App\Models\Location;
use App\Models\Media;
use App\Models\Membership;
use App\Models\PublishSurface;
use App\Models\Site;
use App\Models\TechDevice;
use App\Models\User;
use Illuminate\Database\Seeder;
use PumpItUp\CoreTenancy\Product;
use RuntimeException;

/**
 * One complete demo company for local work and tests: an Account entitled to Job Capture, a site with a store,
 * an Owner, a Manager and a tech, a customer, and jobs at each stage with media and publish surfaces.
 * Run it by name (`php artisan db:seed --class=DemoTenantSeeder`); it refuses to run in production and is not
 * part of DatabaseSeeder.
 */
class DemoTenantSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('The demo tenant is never seeded in production.');
        }

        $account = Account::factory()->direct()->withProducts(Product::JobCapture)->create(['name' => 'Demo Basement Co.']);
        $site = Site::factory()->create(['account_id' => $account->id, 'brand_name' => 'Demo Basement Co.']);
        $location = Location::factory()->create(['site_id' => $site->id, 'name' => 'Demo Basement Co. — Main Office']);

        $people = [
            'owner' => User::factory()->owner()->create(['name' => 'Demo Owner']),
            'manager' => User::factory()->manager()->create(['name' => 'Demo Manager']),
            'tech' => $tech = User::factory()->tech()->create(['name' => 'Demo Tech']),
        ];
        foreach ($people as $role => $user) {
            Membership::create(['user_id' => $user->id, 'account_id' => $account->id, 'site_id' => $site->id, 'role' => $role]);
        }
        $device = TechDevice::factory()->create(['site_id' => $site->id, 'user_id' => $tech->id, 'name' => 'Demo Tech']);

        $customer = Customer::factory()->create(['site_id' => $site->id]);

        $base = ['site_id' => $site->id, 'location_id' => $location->id, 'customer_id' => $customer->id, 'tech_id' => $device->id,
            'client_name_full' => $customer->full_name, 'client_name_display' => $customer->display_name];

        $captured = Job::factory()->create($base + ['status' => JobStatus::Captured]);
        $this->photos($captured);

        $published = Job::factory()->published()->create($base + [
            'wp_post_id' => 101,
            'consent_status' => ConsentStatus::Granted, 'consent_source' => 'joby_invoice', 'consent_at' => now(),
        ]);
        $this->photos($published);
        PublishSurface::factory()->for($published, 'job')->done('101')->create();
        PublishSurface::factory()->for($published, 'job')->surface(PublishSurfaceKind::Social)->create();
        PublishSurface::factory()->for($published, 'job')->surface(PublishSurfaceKind::ReviewRequest)->create();
    }

    private function photos(Job $job): void
    {
        foreach ([MediaTag::Before, MediaTag::After] as $i => $tag) {
            Media::factory()->for($job, 'job')->create(['site_id' => $job->site_id, 'tag' => $tag, 'sort' => $i]);
        }
    }
}
