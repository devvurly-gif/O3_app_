<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Support\BusinessDate;
use Illuminate\Support\Carbon;
use Tests\Concerns\RefreshTenantDatabase;
use Tests\TestCase;

class BusinessDateTest extends TestCase
{
    use RefreshTenantDatabase;

    public function test_ahead_of_utc_the_business_date_is_already_tomorrow(): void
    {
        Setting::set('locale', 'timezone', 'Asia/Tokyo');
        $this->travelTo(Carbon::parse('2027-01-31 23:30:00', 'UTC'));

        $this->assertSame('2027-02-01', BusinessDate::today()->toDateString());
        $this->assertSame('2027-01-31', now()->toDateString());   // les horodatages restent en UTC
    }

    public function test_without_a_company_timezone_the_application_one_applies(): void
    {
        Setting::where('st_domain', 'locale')->where('st_key', 'timezone')->delete();
        $this->travelTo(Carbon::parse('2027-01-31 23:30:00', 'UTC'));

        $this->assertSame('2027-01-31', BusinessDate::today()->toDateString());
    }
}
