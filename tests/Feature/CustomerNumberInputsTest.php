<?php

namespace Tests\Feature;

use App\Filament\Resources\CustomersResource\Pages\EditCustomers;
use App\Models\Customers;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerNumberInputsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create());
    }

    public function test_numbers_are_saved_in_one_format(): void
    {
        $customer = $this->customer();

        $this->edit($customer, [
            'tazkira' => '۱۴۰۱۰۶۰۰۰۰۱۶۴',
            'mobile_number' => '079-123-4567',
            'responsable_tazkira' => '1402-0700-00265',
        ])->assertHasNoFormErrors();

        $customer->refresh();
        $this->assertSame('1401-0600-00164', $customer->tazkira);
        $this->assertSame('0791234567', $customer->mobile_number);
        $this->assertSame('1402-0700-00265', $customer->responsable_tazkira);
    }

    public function test_incomplete_numbers_are_rejected_with_an_example(): void
    {
        $this->edit($this->customer(), [
            'tazkira' => '1401-0600-001',
            'mobile_number' => '089-123-4567',
            'responsable_tazkira' => '1401',
            'responsable_mobile_number' => '079-123',
        ])
            ->assertHasFormErrors(['tazkira', 'mobile_number', 'responsable_tazkira', 'responsable_mobile_number'])
            ->assertSee('تذکره نمبر باید پوره ۱۳ عددونه وي')
            ->assertSee('د اړیکو شمېره باید ۱۰ عددونه وي');
    }

    public function test_an_older_number_can_stay_but_not_change_to_another_wrong_one(): void
    {
        $customer = $this->customer(['tazkira' => '123456']);

        $this->edit($customer, ['name' => 'Changed'])->assertHasNoFormErrors();
        $this->assertSame('123456', $customer->refresh()->tazkira);

        $this->edit($customer, ['tazkira' => '1234567'])->assertHasFormErrors(['tazkira']);
    }

    /**
     * @param  array<string, string>  $data
     */
    private function edit(Customers $customer, array $data): Testable
    {
        return Livewire::test(EditCustomers::class, ['record' => $customer->getRouteKey()])
            ->fillForm($data)
            ->call('save');
    }

    /**
     * @param  array<string, string>  $attributes
     */
    private function customer(array $attributes = []): Customers
    {
        return Customers::create([
            'name' => 'Test',
            'father_name' => 'Test',
            'grand_father_name' => 'Test',
            'province' => 'کابل',
            'village' => 'کابل',
            'tazkira' => '1400-0000-00000',
            'mobile_number' => '0799999999',
            'job' => 'test',
            'Customer_image' => UploadedFile::fake()->create('test.png', 1)->store('Customers_images', 'public'),
            ...$attributes,
        ]);
    }
}
