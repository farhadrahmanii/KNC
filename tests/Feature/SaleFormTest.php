<?php

namespace Tests\Feature;

use App\Filament\Resources\CustomerNumerahaResource\Pages\CreateCustomerNumeraha;
use App\Filament\Resources\CustomerNumerahaResource\Pages\EditCustomerNumeraha;
use App\Models\CustomerNumeraha;
use App\Models\Customers;
use App\Models\Numeraha;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Tests\TestCase;

class SaleFormTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create());
    }

    public function test_a_later_installment_is_added_to_the_ones_already_paid(): void
    {
        $sale = $this->sale(['first_phase' => 1000, 'second_phase' => 2000, 'payed_price' => 3000]);

        Livewire::test(EditCustomerNumeraha::class, ['record' => $sale->id])
            ->set('data.third_phase', '500.50')
            ->assertSet('data.payed_price', 3500.5)
            ->call('save')
            ->assertHasNoFormErrors();

        $sale->refresh();
        $this->assertEquals(3500.5, $sale->payed_price);
        $this->assertEquals(1000, $sale->first_phase);
        $this->assertEquals(500.5, $sale->third_phase);
    }

    public function test_correcting_or_clearing_an_installment_updates_the_paid_total(): void
    {
        $sale = $this->sale(['first_phase' => 1000, 'second_phase' => 2000, 'payed_price' => 3000]);

        Livewire::test(EditCustomerNumeraha::class, ['record' => $sale->id])
            ->set('data.first_phase', '1500')
            ->assertSet('data.payed_price', 3500.0)
            ->set('data.second_phase', '')
            ->assertSet('data.payed_price', 1500.0);
    }

    public function test_saving_a_sale_without_changes_keeps_its_amounts(): void
    {
        $sale = $this->sale(['first_phase' => 250000, 'payed_price' => 250000]);

        Livewire::test(EditCustomerNumeraha::class, ['record' => $sale->id])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals(250000, $sale->refresh()->payed_price);
        $this->assertEquals(250000, $sale->first_phase);
    }

    public function test_a_new_sale_adds_up_its_installments(): void
    {
        $sale = $this->sale();

        Livewire::test(CreateCustomerNumeraha::class)
            ->set('data.first_phase', '100')
            ->set('data.second_phase', '50')
            ->set('data.sixth_phase', '25')
            ->assertSet('data.payed_price', 175.0)
            ->fillForm(['customer_id' => $sale->customer_id, 'numeraha_id' => $sale->numeraha_id, 'total_price' => 900])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertEquals(175, CustomerNumeraha::where('numeraha_id', $sale->numeraha_id)->latest('id')->first()->payed_price);
    }

    public function test_documents_with_the_same_name_are_kept_apart(): void
    {
        $paths = [];

        foreach ([30, 60] as $width) {
            $sale = $this->sale();

            Livewire::test(EditCustomerNumeraha::class, ['record' => $sale->id])
                ->fillForm([
                    'multipleDocs' => [UploadedFile::fake()->image('سند ۱.jpg', $width, 10)],
                    'bank_receipts' => [UploadedFile::fake()->image('سند ۱.jpg', $width, 20)],
                ])
                ->call('save')
                ->assertHasNoFormErrors();

            $sale->refresh();
            $this->assertSame([$width, 10], $this->imageSize($sale->multipleDocs[0]));
            $this->assertSame([$width, 20], $this->imageSize($sale->bank_receipts[0]));
            array_push($paths, $sale->multipleDocs[0], $sale->bank_receipts[0]);
        }

        $this->assertCount(4, array_unique($paths));
        $this->assertStringStartsWith('customer_numeraha/سند-۱-', $paths[0]);
        $this->assertStringEndsWith('.jpg', $paths[0]);
        $this->assertSame([30, 10], $this->imageSize($paths[0]));
    }

    public function test_the_deed_pdf_shows_district_and_village_in_their_own_rows(): void
    {
        $sale = $this->sale();
        $data = null;
        View::composer('numerahDocs', function ($view) use (&$data): void {
            $data ??= $view->getData();
        });

        ob_start();
        try {
            $this->get(route('download.soldDocs', $sale->id))->assertOk();
        } finally {
            ob_end_clean();
        }

        $html = view('numerahDocs', $data)->render();
        $this->assertSame('District X', $this->rowValue($html, 'ولسوالی'));
        $this->assertSame('Village X', $this->rowValue($html, 'کلی'));
        $this->assertSame('1401-0600-00164', $this->rowValue($html, 'د تذکری شمیره'));
    }

    private function sale(array $attributes = []): CustomerNumeraha
    {
        $customer = Customers::create([
            'name' => 'Sale Form Test',
            'district' => 'District X',
            'village' => 'Village X',
            'tazkira' => '1401-0600-00164',
            'mobile_number' => '0791234567',
        ]);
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

        return CustomerNumeraha::create($attributes + [
            'customer_id' => $customer->id,
            'numeraha_id' => $plot->id,
            'payed_price' => 100,
            'total_price' => 900000,
        ]);
    }

    private function imageSize(string $path): array
    {
        return array_slice(getimagesizefromstring(Storage::disk('public')->get($path)), 0, 2);
    }

    private function rowValue(string $html, string $label): string
    {
        $this->assertSame(1, preg_match('/<td>'.preg_quote($label, '/').'<\/td>\s*<td[^>]*>([^<]*)/u', $html, $match));

        return trim($match[1]);
    }
}
