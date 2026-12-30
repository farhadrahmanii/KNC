<?php

namespace Tests\Feature;

use App\Filament\Resources\CustomerNumerahaResource\Pages\CreateCustomerNumeraha;
use App\Filament\Resources\CustomersResource;
use App\Filament\Resources\CustomersResource\Pages\CreateCustomers;
use App\Filament\Resources\CustomersResource\Pages\CustomerFingers;
use App\Filament\Resources\CustomersResource\Pages\ListCustomers;
use App\Http\Controllers\SharwaliTarifa;
use App\Models\CustomerFingerprint;
use App\Models\Customers;
use App\Models\User;
use App\Support\PendingCustomerFingers;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerFingerprintTest extends TestCase
{
    use DatabaseTransactions;

    private const TEMPLATE = 'VEVTVFRFTVBMQVRF';

    // A one pixel PNG.
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    private User $staff;

    private Customers $customer;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.fingerprint.helper_secret' => 'test-secret', 'app.url' => 'http://localhost']);

        // Both disks are swapped for throwaway folders, so no test leaves a picture behind.
        Storage::fake('local');
        Storage::fake('public');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->staff = User::factory()->create();
        $this->customer = Customers::create(['name' => 'Finger Test', 'tazkira' => '1401-0600-00164']);
        $this->actingAs($this->staff);
    }

    public function test_a_guest_is_sent_to_the_login_page_on_every_route(): void
    {
        $this->save(1)->assertOk();
        auth()->logout();

        $id = $this->customer->id;

        $this->get('/fingerprint/customers/templates')->assertRedirect('/admin/login');
        $this->post("/fingerprint/customers/{$id}/fingers/1")->assertRedirect('/admin/login');
        $this->post("/fingerprint/customers/{$id}/fingers/1/missing")->assertRedirect('/admin/login');
        $this->post('/fingerprint/customers/pending/'.Str::uuid().'/fingers/1')->assertRedirect('/admin/login');
        $this->post('/fingerprint/customers/pending/'.Str::uuid().'/fingers/1/missing')->assertRedirect('/admin/login');
        $this->post('/fingerprint/customers/search-result')->assertRedirect('/admin/login');
        $this->get("/customers/{$id}/fingerprints/1/image")->assertRedirect('/admin/login');
        $this->get("/admin/customers/{$id}/fingers")->assertRedirect('/admin/login');
    }

    public function test_a_saved_finger_is_encrypted_on_disk_and_in_the_database(): void
    {
        $this->save(1)
            ->assertOk()
            ->assertJson(['finger' => 1, 'status' => 'enrolled'])
            ->assertJsonMissingPath('template');

        $path = "customer_fingerprints/{$this->customer->id}/1.enc";
        $stored = Storage::disk('local')->get($path);
        $this->assertNotNull($stored);
        $this->assertStringNotContainsString('PNG', $stored);
        $this->assertSame(self::PNG, Crypt::decryptString($stored));
        Storage::disk('public')->assertDirectoryEmpty('/');

        $row = DB::table('customer_fingerprints')->where('customer_id', $this->customer->id)->first();
        $this->assertSame(self::TEMPLATE, Crypt::decryptString($row->template));
        $this->assertSame($path, $row->image_path);
        $this->assertSame('zk9500', $row->reader);
        $this->assertSame($this->staff->id, $row->captured_by);

        $picture = $this->get("/customers/{$this->customer->id}/fingerprints/1/image")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
        $this->assertSame(base64_decode(self::PNG), $picture->getContent());
        $this->assertStringContainsString('no-store', $picture->headers->get('Cache-Control'));

        $this->get("/customers/{$this->customer->id}/fingerprints/2/image")->assertNotFound();
    }

    public function test_a_redo_replaces_the_finger_and_a_missing_mark_clears_it(): void
    {
        $this->save(3);
        $this->save(3, ['template' => 'U2Vjb25k', 'reader' => 'realscan'])->assertOk();

        $fingerprint = $this->customer->fingerprints()->sole();
        $this->assertSame('U2Vjb25k', $fingerprint->template);
        $this->assertSame('realscan', $fingerprint->reader);

        $this->postJson("/fingerprint/customers/{$this->customer->id}/fingers/3/missing", ['reason' => 'cut'])
            ->assertOk()
            ->assertExactJson(['finger' => 3, 'status' => 'missing', 'reason' => 'cut', 'image' => null]);

        $fingerprint->refresh();
        $this->assertNull($fingerprint->template);
        $this->assertNull($fingerprint->image_path);
        $this->assertNull($fingerprint->reader);
        Storage::disk('local')->assertMissing("customer_fingerprints/{$this->customer->id}/3.enc");
        $this->get("/customers/{$this->customer->id}/fingerprints/3/image")->assertNotFound();

        // A missing finger can be taken later.
        $this->save(3)->assertOk()->assertJson(['status' => 'enrolled', 'reason' => null]);

        $events = DB::table('activity_log')
            ->where('causer_id', $this->staff->id)
            ->whereLike('event', 'customer_fingerprint%')
            ->orderBy('id');
        $this->assertSame(
            ['customer_fingerprint_enroll', 'customer_fingerprint_replace', 'customer_fingerprint_missing', 'customer_fingerprint_replace'],
            $events->pluck('event')->all(),
        );
        $this->assertStringNotContainsString('U2Vjb25k', $events->get()->toJson());
        $this->assertStringNotContainsString(self::PNG, $events->get()->toJson());
    }

    public function test_a_bad_upload_is_refused_and_saves_nothing(): void
    {
        // The first bytes of a JPEG.
        $this->save(1, ['image' => base64_encode("\xFF\xD8\xFF\xE0".str_repeat('x', 64))])->assertUnprocessable();
        $this->save(1, ['image' => 'not base64!'])->assertUnprocessable();
        $this->save(1, ['image' => base64_encode("\x89PNG\r\n\x1a\n".str_repeat('x', 4 * 1024 * 1024))])->assertUnprocessable();
        $this->save(1, ['template' => 'not base64!'])->assertUnprocessable();
        $this->save(1, ['reader' => 'other'])->assertUnprocessable();
        $this->save(11)->assertUnprocessable();
        $this->save(0)->assertUnprocessable();

        $missing = "/fingerprint/customers/{$this->customer->id}/fingers";
        $this->postJson("{$missing}/1/missing", ['reason' => 'lost'])->assertUnprocessable();
        $this->postJson("{$missing}/11/missing", ['reason' => 'cut'])->assertUnprocessable();

        $this->assertSame(0, $this->customer->fingerprints()->count());
        Storage::disk('local')->assertDirectoryEmpty('/');
    }

    public function test_the_sync_sends_enrolled_templates_and_only_newer_ones_after_a_time(): void
    {
        $other = Customers::create(['name' => 'Finger Test Other', 'tazkira' => '1401-0600-00165']);
        $this->save(1);
        $this->save(2);
        $this->postJson("/fingerprint/customers/{$this->customer->id}/fingers/2/missing", ['reason' => 'injured']);

        $this->travel(10)->minutes();
        $since = now()->subMinute()->utc()->toIso8601String();
        $this->postJson("/fingerprint/customers/{$other->id}/fingers/6", $this->press(['template' => 'T1RIRVI=']))->assertOk();

        $mine = "{$this->customer->id}:1";
        $theirs = "{$other->id}:6";

        $all = $this->getJson('/fingerprint/customers/templates')->assertOk();
        $ours = fn (array $ids): array => array_values(array_intersect($ids, [$mine, "{$this->customer->id}:2", $theirs]));
        $this->assertSame([$mine, $theirs], $ours($all->json('ids')));
        $this->assertSame([$mine, $theirs], $ours(array_column($all->json('changed'), 'id')));
        $this->assertContains(['id' => $mine, 'template' => self::TEMPLATE], $all->json('changed'));

        $newer = $this->getJson('/fingerprint/customers/templates?since='.urlencode($since))->assertOk();
        $this->assertSame([$mine, $theirs], $ours($newer->json('ids')));
        $this->assertSame([$theirs], $ours(array_column($newer->json('changed'), 'id')));
        $this->assertNotNull($newer->json('synced_at'));
    }

    public function test_a_search_result_names_the_customer_and_is_logged(): void
    {
        $this->save(6);

        $this->postJson('/fingerprint/customers/search-result', ['id' => "{$this->customer->id}:6"])
            ->assertOk()
            ->assertExactJson([
                'customer_id' => $this->customer->id,
                'name' => $this->customer->name,
                'customer_code' => $this->customer->refresh()->customer_code,
                'url' => CustomersResource::getUrl('view', ['record' => $this->customer]),
            ]);

        $this->postJson('/fingerprint/customers/search-result', ['id' => null])->assertOk()->assertExactJson([]);
        $this->postJson('/fingerprint/customers/search-result', ['id' => "{$this->customer->id}:7"])->assertUnprocessable();
        $this->postJson('/fingerprint/customers/search-result', ['id' => 'x'])->assertUnprocessable();

        $searches = DB::table('activity_log')
            ->where('causer_id', $this->staff->id)
            ->where('event', 'customer_fingerprint_search')
            ->orderBy('id')
            ->get();
        $this->assertSame([true, false], $searches->map(fn (object $row): bool => json_decode($row->properties)->found)->all());
        $this->assertSame($this->customer->id, (int) $searches->first()->subject_id);
    }

    public function test_the_sale_document_prints_the_right_thumb_then_the_left_then_nothing(): void
    {
        $probe = new class extends SharwaliTarifa
        {
            public function thumb(Customers $customer): ?string
            {
                return $this->thumbImagePath($customer);
            }
        };

        $this->assertNull($probe->thumb($this->customer));

        $left = base64_encode(base64_decode(self::PNG).'left');
        $this->save(6, ['image' => $left]);
        $this->save(2);
        $this->assertThumb(base64_decode($left), $probe->thumb($this->customer));

        $this->save(1);
        $this->assertThumb(base64_decode(self::PNG), $probe->thumb($this->customer));

        $this->postJson("/fingerprint/customers/{$this->customer->id}/fingers/1/missing", ['reason' => 'cut']);
        $this->assertThumb(base64_decode($left), $probe->thumb($this->customer));
    }

    public function test_deleting_a_customer_deletes_the_fingers_and_the_pictures(): void
    {
        $this->save(1);
        $this->save(2);

        $this->customer->delete();

        $this->assertSame(0, CustomerFingerprint::query()->where('customer_id', $this->customer->id)->count());
        Storage::disk('local')->assertMissing("customer_fingerprints/{$this->customer->id}");
    }

    public function test_the_new_customer_form_needs_ten_fingers_or_the_skip_box(): void
    {
        $this->get(CustomersResource::getUrl('create'))
            ->assertOk()
            ->assertSee('customer-finger-capture')
            ->assertSee('customers\\/pending\\/', false);

        $page = Livewire::test(CreateCustomers::class)->fillForm($this->newCustomer('Finger Create Test'));
        $token = $page->get('data.fingers_token');
        $pending = "/fingerprint/customers/pending/{$token}/fingers";

        foreach (range(1, 9) as $finger) {
            $this->postJson("{$pending}/{$finger}", $this->press())
                ->assertOk()
                ->assertExactJson(['finger' => $finger, 'status' => 'enrolled', 'reason' => null, 'image' => null]);
        }

        // Nine of ten is not enough, and nothing is saved yet.
        $page->call('create')->assertHasFormErrors(['fingers_token']);
        $this->assertSame(0, Customers::query()->where('name', 'Finger Create Test')->count());

        $this->postJson("{$pending}/10/missing", ['reason' => 'cut'])->assertOk()->assertJson(['status' => 'missing']);
        $this->postJson("{$pending}/11", $this->press())->assertUnprocessable();
        $this->postJson('/fingerprint/customers/pending/not-a-token/fingers/1', $this->press())->assertNotFound();

        $waiting = "customer_fingerprints/pending/{$this->staff->id}/{$token}";
        $this->assertStringNotContainsString(self::TEMPLATE, Storage::disk('local')->get("{$waiting}/1.enc"));

        $page->call('create')->assertHasNoFormErrors();

        $created = Customers::query()->where('name', 'Finger Create Test')->sole();
        $page->assertRedirect(CustomersResource::getUrl('view', ['record' => $created]));

        $this->assertSame(9, $created->fingerprints()->where('status', 'enrolled')->count());
        $this->assertSame('cut', $created->fingerprints()->where('finger', 10)->sole()->missing_reason);
        $this->assertSame(self::TEMPLATE, $created->fingerprints()->where('finger', 1)->sole()->template);
        $this->assertSame($this->staff->id, $created->fingerprints()->where('finger', 1)->sole()->captured_by);
        $this->assertSame(self::PNG, Crypt::decryptString(Storage::disk('local')->get("customer_fingerprints/{$created->id}/1.enc")));
        Storage::disk('local')->assertMissing($waiting);
        $this->get("/customers/{$created->id}/fingerprints/1/image")->assertOk();
    }

    public function test_the_skip_box_saves_the_customer_and_opens_the_fingers_page(): void
    {
        $page = Livewire::test(CreateCustomers::class)->fillForm($this->newCustomer('Finger Skip Test'));
        $token = $page->get('data.fingers_token');

        $this->postJson("/fingerprint/customers/pending/{$token}/fingers/2", $this->press())->assertOk();

        // Another staff member cannot use this form's token.
        $this->actingAs(User::factory()->create());
        $this->assertSame([], PendingCustomerFingers::all(auth()->id(), $token));
        $this->actingAs($this->staff);

        $page->fillForm(['fingers_skip' => true])->call('create')->assertHasNoFormErrors();

        $created = Customers::query()->where('name', 'Finger Skip Test')->sole();
        $page->assertRedirect(CustomersResource::getUrl('fingers', ['record' => $created]));

        // The one finger that was pressed is kept.
        $this->assertSame([2], $created->fingerprints()->pluck('finger')->all());
    }

    public function test_the_fingers_page_the_details_page_and_the_list_show_the_slots(): void
    {
        $this->save(1);
        $this->postJson("/fingerprint/customers/{$this->customer->id}/fingers/2/missing", ['reason' => 'unreadable']);

        $this->get(CustomersResource::getUrl('fingers', ['record' => $this->customer]))
            ->assertOk()
            ->assertSee('customer-finger-capture')
            ->assertSee('نه لوستل کېږي')
            ->assertSee(CustomersResource::getUrl('view', ['record' => $this->customer]), false);

        $other = Customers::create(['name' => 'Finger Test Other', 'tazkira' => '1401-0600-00165']);
        Livewire::test(CustomerFingers::class, ['record' => $this->customer->id])
            ->call('otherCustomer', $other->id)
            ->assertReturned([
                'name' => $other->name,
                'customer_code' => $other->refresh()->customer_code,
                'url' => CustomersResource::getUrl('view', ['record' => $other]),
            ]);

        $this->get(CustomersResource::getUrl('view', ['record' => $this->customer]))
            ->assertOk()
            ->assertSee('ښي لاس بټه ګوته')
            ->assertSee('کیڼ لاس کوچنۍ ګوته')
            ->assertSee("/customers/{$this->customer->id}/fingerprints/1/image", false)
            ->assertSee('نشته: نه لوستل کېږي')
            ->assertSee(CustomersResource::getUrl('fingers', ['record' => $this->customer]), false);
        $this->assertDatabaseHas('activity_log', [
            'event' => 'customer_fingerprints_viewed',
            'causer_id' => $this->staff->id,
            'subject_id' => $this->customer->id,
        ]);

        Livewire::test(ListCustomers::class)
            ->assertActionVisible('fingerSearch')
            ->filterTable('unfinished_fingers')
            ->assertCanSeeTableRecords([$this->customer])
            ->assertTableColumnFormattedStateSet('fingerprints_count', '2 / 10', (string) $this->customer->id);

        foreach (range(3, 10) as $finger) {
            $this->save($finger);
        }

        Livewire::test(ListCustomers::class)
            ->filterTable('unfinished_fingers')
            ->assertCanNotSeeTableRecords([$this->customer]);
    }

    public function test_the_search_buttons_show_on_the_admin_pages(): void
    {
        $this->get('/admin')->assertOk()->assertSee('customer-finger-search');

        Livewire::test(CreateCustomerNumeraha::class)->assertFormComponentActionVisible('customer_id', 'fingerSearch');
    }

    public function test_an_empty_secret_turns_the_feature_off(): void
    {
        $this->save(1);
        config(['services.fingerprint.helper_secret' => null]);

        $id = $this->customer->id;
        $this->getJson('/fingerprint/customers/templates')->assertNotFound();
        $this->save(2)->assertNotFound();
        $this->postJson("/fingerprint/customers/{$id}/fingers/2/missing", ['reason' => 'cut'])->assertNotFound();
        $this->postJson('/fingerprint/customers/search-result', ['id' => "{$id}:1"])->assertNotFound();
        $this->postJson('/fingerprint/customers/pending/'.Str::uuid().'/fingers/1', $this->press())->assertNotFound();

        // The new customer form has no fingers part, so it saves as before.
        Livewire::test(CreateCustomers::class)
            ->assertFormFieldIsHidden('fingers_token')
            ->fillForm($this->newCustomer('Finger Off Test'))
            ->call('create')
            ->assertHasNoFormErrors();

        // Pictures taken earlier still show.
        $this->get("/customers/{$id}/fingerprints/1/image")->assertOk();

        $this->get('/admin')->assertOk()->assertDontSee('customer-finger-search');
        Livewire::test(ListCustomers::class)->assertActionHidden('fingerSearch');
        Livewire::test(CreateCustomerNumeraha::class)->assertFormComponentActionHidden('customer_id', 'fingerSearch');

        $this->get(CustomersResource::getUrl('fingers', ['record' => $this->customer]))
            ->assertOk()
            ->assertSee('په دې سایټ کې د ګوتې نښه فعاله نه ده.')
            ->assertSee(CustomersResource::getUrl('view', ['record' => $this->customer]), false);
    }

    /**
     * @param  array<string, string>  $overrides
     */
    private function save(int $finger, array $overrides = []): TestResponse
    {
        return $this->postJson("/fingerprint/customers/{$this->customer->id}/fingers/{$finger}", $this->press($overrides));
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function press(array $overrides = []): array
    {
        return $overrides + ['template' => self::TEMPLATE, 'image' => self::PNG, 'reader' => 'zk9500'];
    }

    /**
     * @return array<string, mixed>
     */
    private function newCustomer(string $name): array
    {
        return [
            'name' => $name,
            'tazkira' => '1401-0600-00166',
            'Customer_image' => UploadedFile::fake()->image('photo.jpg', 10, 10),
        ];
    }

    private function assertThumb(string $expected, ?string $path): void
    {
        $this->assertNotNull($path);

        try {
            $this->assertStringStartsWith(storage_path('app'.DIRECTORY_SEPARATOR.'tmp'), $path);
            $this->assertSame($expected, file_get_contents($path));
        } finally {
            unlink($path);
        }
    }
}
