<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\Login;
use App\Livewire\FingerprintForm;
use App\Models\User;
use App\Models\UserFingerprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class FingerprintLoginTest extends TestCase
{
    use DatabaseTransactions;

    private const SECRET = 'test-secret';

    private const TEMPLATE = 'VEVTVFRFTVBMQVRF';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.fingerprint.helper_secret' => self::SECRET, 'app.url' => 'http://localhost']);
        $this->user = User::factory()->create();
        $this->user->fingerprints()->create(['slot' => 1, 'template' => self::TEMPLATE]);
    }

    public function test_password_and_finger_together_sign_the_staff_member_in(): void
    {
        $this->passwordStep($this->user)->assertDispatched('fingerprint-required')->assertNoRedirect();
        $this->assertGuest();

        $this->postJson('/fingerprint/login', $this->match())
            ->assertOk()
            ->assertJson(['redirect' => url('/admin')]);

        $this->assertAuthenticatedAs($this->user);
        $this->assertDatabaseHas('activity_log', ['event' => 'fingerprint_login', 'causer_id' => $this->user->id]);
    }

    public function test_a_finger_without_the_password_step_is_refused(): void
    {
        $this->postJson('/fingerprint/challenge')->assertForbidden();
        $this->getJson('/fingerprint/templates')->assertForbidden();
        $this->postJson('/fingerprint/login', $this->signed('any'))->assertForbidden();

        $this->assertGuest();
    }

    public function test_a_wrong_password_does_not_open_the_finger_step(): void
    {
        $this->passwordStep($this->user, 'wrong')->assertHasErrors('data.email')->assertNotDispatched('fingerprint-required');

        $this->postJson('/fingerprint/challenge')->assertForbidden();
    }

    public function test_the_finger_step_expires(): void
    {
        $this->passwordStep($this->user);
        $this->travel(6)->minutes();

        $this->postJson('/fingerprint/challenge')->assertForbidden();
    }

    public function test_another_staff_members_finger_is_refused(): void
    {
        $other = User::factory()->create();
        $other->fingerprints()->create(['slot' => 1, 'template' => 'T1RIRVI=']);

        $this->passwordStep($this->user);
        $nonce = $this->nonce();
        $this->postJson('/fingerprint/login', [
            'user_id' => $other->id,
            'slot' => 1,
            'nonce' => $nonce,
            'signature' => hash_hmac('sha256', "{$other->id}|1|{$nonce}|T1RIRVI=", self::SECRET),
        ])->assertUnprocessable();

        $this->assertGuest();
    }

    public function test_an_unsigned_or_swapped_match_is_refused_and_logged(): void
    {
        $this->passwordStep($this->user);

        $this->postJson('/fingerprint/login', ['slot' => 1, 'nonce' => $this->nonce()])->assertUnprocessable();
        $this->postJson('/fingerprint/login', $this->match(template: 'QVRUQUNLRVI='))->assertUnprocessable();

        $this->assertGuest();
        $this->assertDatabaseHas('activity_log', [
            'event' => 'fingerprint_login_failed',
            'causer_id' => null,
            'properties->user_id' => $this->user->id,
        ]);
    }

    public function test_a_nonce_works_only_once(): void
    {
        $this->passwordStep($this->user);
        $match = $this->match();

        $this->postJson('/fingerprint/login', $match)->assertOk();
        auth()->logout();
        $this->passwordStep($this->user);
        $this->postJson('/fingerprint/login', $match)->assertUnprocessable();

        $this->assertGuest();
    }

    public function test_password_and_finger_share_five_tries(): void
    {
        $this->passwordStep($this->user);

        foreach (range(1, 4) as $try) {
            $this->postJson('/fingerprint/login')->assertUnprocessable();
        }

        $this->postJson('/fingerprint/login', $this->match())->assertTooManyRequests();
    }

    public function test_only_the_waiting_staff_members_templates_are_sent(): void
    {
        User::factory()->create()->fingerprints()->create(['slot' => 1, 'template' => 'T1RIRVI=']);
        $this->passwordStep($this->user);

        $this->getJson('/fingerprint/templates')
            ->assertOk()
            ->assertExactJson(['templates' => [
                ['user_id' => $this->user->id, 'slot' => 1, 'template' => self::TEMPLATE],
            ]]);
    }

    public function test_password_alone_works_without_an_enrolled_finger_and_when_fingerprint_is_off(): void
    {
        $newStaff = User::factory()->create();
        $this->passwordStep($newStaff)->assertRedirect();
        $this->assertAuthenticatedAs($newStaff);
        auth()->logout();

        // A site without a secret cannot check fingers.
        config(['services.fingerprint.helper_secret' => null]);
        $this->passwordStep($this->user)->assertRedirect();
        $this->assertAuthenticatedAs($this->user);
    }

    public function test_the_live_https_site_needs_the_finger_too(): void
    {
        $this->passwordStep($this->user);

        $this->getJson('https://localhost/fingerprint/templates')->assertOk()->assertJsonCount(1, 'templates');
    }

    public function test_login_page_shows_the_password_form_and_the_finger_note(): void
    {
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('wire:model="data.password"', false)
            ->assertSee('ګوته بیا کېږدئ');
    }

    public function test_staff_can_enroll_and_replace_only_their_own_slots(): void
    {
        $other = User::factory()->create();

        $this->actingAs($other)->get('/admin/my-profile')->assertOk()->assertSee('د ګوتې نښه');

        $form = Livewire::actingAs($other)->test(FingerprintForm::class);
        $form->call('save', 2, 'Rklyc3Q=')->assertHasNoErrors()->assertReturned(true);
        $form->call('save', 2, 'U2Vjb25k')->assertHasNoErrors();
        $form->call('save', 3, 'VGhpcmQ=')->assertHasErrors('slot');
        $form->call('save', 1, 'not base64!')->assertHasErrors('template')->assertReturned(null);

        $this->assertSame([2 => 'U2Vjb25k'], $other->fingerprints()->pluck('template', 'slot')->all());
        $this->assertSame([1 => self::TEMPLATE], $this->user->fingerprints()->pluck('template', 'slot')->all());

        $events = DB::table('activity_log')->where('causer_id', $other->id)->whereLike('event', 'fingerprint%');
        $this->assertSame(['fingerprint_enroll', 'fingerprint_replace'], $events->orderBy('id')->pluck('event')->all());
        $this->assertStringNotContainsString('U2Vjb25k', $events->get()->toJson());
    }

    public function test_templates_are_encrypted_in_the_database_and_older_plain_rows_are_converted_once(): void
    {
        $row = fn (): string => DB::table('user_fingerprints')->where('user_id', $this->user->id)->value('template');
        $this->assertSame(self::TEMPLATE, Crypt::decryptString($row()));

        DB::table('user_fingerprints')->where('user_id', $this->user->id)->update(['template' => self::TEMPLATE]);
        $migration = require database_path('migrations/2026_12_29_120000_encrypt_user_fingerprint_templates.php');
        $migration->up();
        $migration->up();
        $this->assertSame(self::TEMPLATE, Crypt::decryptString($row()));

        $migration->down();
        $this->assertSame(self::TEMPLATE, $row());
    }

    public function test_a_guest_cannot_enroll(): void
    {
        $this->get('/admin/my-profile')->assertRedirect('/admin/login');
    }

    public function test_deleting_a_user_deletes_their_fingerprints(): void
    {
        $this->user->delete();

        $this->assertSame(0, UserFingerprint::query()->where('user_id', $this->user->id)->count());
    }

    private function passwordStep(User $user, string $password = 'password'): Testable
    {
        return Livewire::test(Login::class)
            ->set('data.email', $user->email)
            ->set('data.password', $password)
            ->call('authenticate');
    }

    private function nonce(): string
    {
        return $this->postJson('/fingerprint/challenge')->assertOk()->json('nonce');
    }

    /**
     * @return array{user_id: int, slot: int, nonce: string, signature: string}
     */
    private function match(string $template = self::TEMPLATE): array
    {
        return $this->signed($this->nonce(), $template);
    }

    /**
     * @return array{user_id: int, slot: int, nonce: string, signature: string}
     */
    private function signed(string $nonce, string $template = self::TEMPLATE): array
    {
        return [
            'user_id' => $this->user->id,
            'slot' => 1,
            'nonce' => $nonce,
            'signature' => hash_hmac('sha256', "{$this->user->id}|1|{$nonce}|{$template}", self::SECRET),
        ];
    }
}
