<?php

namespace Tests\Feature;

use App\Filament\Resources\CustomersResource\Pages\CreateCustomers;
use App\Filament\Resources\CustomersResource\Pages\ListCustomers;
use App\Filament\Resources\CustomersResource\Pages\ViewCustomers;
use App\Filament\Resources\CustomersResource\RelationManagers\NumerahasRelationManager;
use App\Filament\Resources\NumerahaResource\Pages\ListNumerahas;
use App\Filament\Resources\NumerahaResource\Pages\ViewNumeraha;
use App\Filament\Resources\NumerahaResource\RelationManagers\CustomersRelationManager;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\CustomerNumeraha;
use App\Models\Customers;
use App\Models\Numeraha;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use ReflectionClass;
use Tests\TestCase;

class AdminListsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create());
    }

    /**
     * Windows loads a class whose name has the wrong letter case, the Linux server does not.
     */
    public function test_relation_managers_are_named_with_their_exact_letter_case(): void
    {
        $checked = 0;

        foreach (Filament::getPanel('admin')->getResources() as $resource) {
            foreach (array_filter($resource::getRelations(), 'is_string') as $relation) {
                $this->assertSame((new ReflectionClass($relation))->getName(), $relation, $resource);
                $checked++;
            }
        }

        $this->assertGreaterThan(0, $checked);
    }

    public function test_customers_can_be_searched_by_name(): void
    {
        $customer = $this->customerWithSales([[1000, 900]]);
        $other = Customers::create(['name' => 'Someone Else', 'tazkira' => '1401-0600-00164']);

        Livewire::test(ListCustomers::class)
            ->set('tableRecordsPerPage', 'all')
            ->searchTable('Debt Filter Test')
            ->assertCanSeeTableRecords([$customer])
            ->assertCanNotSeeTableRecords([$other]);

        $plot = $customer->numerahas()->sole();
        Livewire::test(CustomersRelationManager::class, ['ownerRecord' => $plot, 'pageClass' => ViewNumeraha::class])
            ->searchTable('Debt Filter Test')
            ->assertCanSeeTableRecords([$customer]);
        Livewire::test(NumerahasRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => ViewCustomers::class])
            ->searchTable($plot->numera_id)
            ->assertCanSeeTableRecords([$plot]);
    }

    public function test_customer_debt_filters_use_the_whole_debt_of_each_customer(): void
    {
        $owesLittle = $this->customerWithSales([[1000, 900]]);
        $owesOnTwoPlots = $this->customerWithSales([[1000, 700], [900, 600]]);
        $paidUp = $this->customerWithSales([[1000, 1000]]);
        $noSale = $this->customerWithSales([]);
        // 900 paid of 1000 on one plot, overpaid on the other: still in debt.
        $mixed = $this->customerWithSales([[1000, 900], [100, 5000]]);

        $all = Livewire::test(ListCustomers::class)->set('tableRecordsPerPage', 'all')->searchTable('Debt Filter Test');

        $all->filterTable('ټول قرزداران')
            ->assertCanSeeTableRecords([$owesLittle, $owesOnTwoPlots, $mixed])
            ->assertCanNotSeeTableRecords([$paidUp, $noSale])
            ->resetTableFilters()
            ->filterTable('due_price_range', ['min_due_price' => '500'])
            ->assertCanSeeTableRecords([$owesOnTwoPlots])
            ->assertCanNotSeeTableRecords([$owesLittle, $mixed, $paidUp, $noSale])
            ->resetTableFilters()
            ->filterTable('due_price_range', ['max_due_price' => '500'])
            ->assertCanSeeTableRecords([$owesLittle, $mixed])
            ->assertCanNotSeeTableRecords([$owesOnTwoPlots, $paidUp, $noSale])
            ->resetTableFilters()
            ->assertCanSeeTableRecords([$owesLittle, $owesOnTwoPlots, $paidUp, $noSale, $mixed]);
    }

    public function test_two_customer_photos_with_the_same_name_are_kept_apart(): void
    {
        // With fingerprints on, the form asks for ten fingers. This test is about the photos only.
        config(['services.fingerprint.helper_secret' => null]);

        foreach ([30, 60] as $width) {
            Livewire::test(CreateCustomers::class)
                ->fillForm([
                    'name' => "Photo Test {$width}",
                    'tazkira' => '1401-0600-00164',
                    'mobile_number' => '0791234567',
                    'Customer_image' => UploadedFile::fake()->image('photo.jpg', $width, 10),
                    'responsable_image' => UploadedFile::fake()->image('photo.jpg', $width, 20),
                ])
                ->call('create')
                ->assertHasNoFormErrors();
        }

        foreach ([30, 60] as $width) {
            $customer = Customers::where('name', "Photo Test {$width}")->sole();
            $this->assertSame([$width, 10], $this->imageSize($customer->Customer_image));
            $this->assertSame([$width, 20], $this->imageSize($customer->responsable_image));
        }
    }

    public function test_plots_can_be_archived_but_not_deleted_in_bulk(): void
    {
        Livewire::test(ListNumerahas::class)
            ->assertTableBulkActionDoesNotExist('delete')
            ->assertTableBulkActionExists('archive');
    }

    public function test_users_can_be_searched(): void
    {
        $user = User::factory()->create(['name' => 'Searchable Person']);

        Livewire::test(ListUsers::class)
            ->searchTable('Searchable Person')
            ->assertCanSeeTableRecords([$user])
            ->assertCountTableRecords(1);
    }

    public function test_an_email_that_is_already_used_is_refused_with_a_message(): void
    {
        $user = User::factory()->create();

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Second', 'email' => $user->email, 'password' => 'secret-1234'])
            ->call('create')
            ->assertHasFormErrors(['email' => 'unique'])
            ->assertSee('دا ایمیل آدرس مخکې ثبت شوی دی.')
            ->fillForm(['email' => 'free-'.uniqid().'@example.test'])
            ->call('create')
            ->assertHasNoFormErrors();

        Livewire::test(EditUser::class, ['record' => $user->id])
            ->fillForm(['name' => 'Renamed', 'password' => 'secret-1234'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('Renamed', $user->refresh()->name);
    }

    /**
     * @param  list<array{int, int}>  $sales  price and paid amount of each sale
     */
    private function customerWithSales(array $sales): Customers
    {
        $customer = Customers::create(['name' => 'Debt Filter Test', 'tazkira' => '1401-0600-00164']);

        foreach ($sales as [$price, $paid]) {
            $plot = Numeraha::create([
                'numera_id' => 'TEST-'.uniqid(),
                'numera_type' => 'HD',
                'Land_Area' => '100',
                'north' => 'n',
                'south' => 's',
                'east' => 'e',
                'west' => 'w',
                'date' => '2026-01-01',
            ]);
            CustomerNumeraha::create([
                'customer_id' => $customer->id,
                'numeraha_id' => $plot->id,
                'total_price' => $price,
                'payed_price' => $paid,
            ]);
        }

        return $customer;
    }

    private function imageSize(string $path): array
    {
        return array_slice(getimagesizefromstring(Storage::disk('public')->get($path)), 0, 2);
    }
}
