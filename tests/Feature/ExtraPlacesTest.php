<?php

namespace Tests\Feature;

use App\Filament\Pages\ManagePlaces;
use App\Models\ExtraPlace;
use App\Models\User;
use App\Support\AfghanistanPlaces;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

class ExtraPlacesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_guest_is_sent_to_login(): void
    {
        $this->get('/admin/manage-places')
            ->assertRedirect('/admin/login');
    }

    public function test_staff_can_delete_an_extra_village(): void
    {
        $user = User::query()->first();
        $this->assertNotNull($user);

        $village = ExtraPlace::addVillage('کابل', 'پغمان', 'ټیسټ حذف کلی');

        $this->assertArrayHasKey('ټیسټ حذف کلی', AfghanistanPlaces::villages('کابل', 'پغمان'));

        Livewire::actingAs($user)
            ->test(ManagePlaces::class)
            ->callTableAction('delete', $village);

        $this->assertNull(ExtraPlace::query()->find($village->id));
        $this->assertArrayNotHasKey('ټیسټ حذف کلی', AfghanistanPlaces::villages('کابل', 'پغمان'));
    }

    public function test_deleting_an_extra_district_also_deletes_its_extra_villages(): void
    {
        $user = User::query()->first();
        $this->assertNotNull($user);

        $district = ExtraPlace::addDistrict('کابل', 'ټیسټ حذف ولسوالی');
        $village = ExtraPlace::addVillage('کابل', 'ټیسټ حذف ولسوالی', 'ټیسټ حذف کلی لاندې');

        Livewire::actingAs($user)
            ->test(ManagePlaces::class)
            ->callTableAction('delete', $district);

        $this->assertNull(ExtraPlace::query()->find($district->id));
        $this->assertNull(ExtraPlace::query()->find($village->id));
        $this->assertArrayNotHasKey('ټیسټ حذف ولسوالی', AfghanistanPlaces::districts('کابل'));
        $this->assertSame([], AfghanistanPlaces::villages('کابل', 'ټیسټ حذف ولسوالی'));
    }
}
