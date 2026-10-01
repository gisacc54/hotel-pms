<?php

namespace Tests\Feature\Guests;

use App\Enums\DocumentType;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\GuestDocument;
use App\Models\Hotel;
use App\Models\User;
use App\Services\Guests\GuestDocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * FR-6.1–6.4 guests and NFR-10 guest ID data: numbers encrypted, never on the page or in the log,
 * revealed only with permission and logged; duplicates found and merged.
 */
class GuestManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $receptionist;

    protected function setUp(): void
    {
        parent::setUp();

        $this->receptionist = $this->actingAsStaff(Role::Receptionist);
    }

    private function guest(array $attributes = []): Guest
    {
        return Guest::factory()->for($this->receptionist->hotel)->create($attributes);
    }

    public function test_a_guest_is_created_with_an_encrypted_id_document(): void
    {
        $this->post('/admin/guests', [
            'first_name' => ' Amina ', 'last_name' => 'Juma', 'email' => 'amina@example.com', 'phone' => '+255 712 345 678',
            'nationality' => 'tz', 'country_code' => 'TZ', 'date_of_birth' => '1990-05-04',
            'document' => ['type' => 'passport', 'number' => 'AB 1234567', 'issuing_country' => 'TZ', 'expiry_date' => '2030-01-01', 'verified' => true],
        ])->assertSessionHasNoErrors();

        $guest = Guest::query()->sole();
        $this->assertSame(['Amina', 'TZ', '255712345678'], [$guest->first_name, $guest->nationality, $guest->phone_digits]);

        $document = GuestDocument::query()->sole();
        $this->assertSame('AB 1234567', $document->number);
        $this->assertSame('4567', $document->number_last4);
        $this->assertSame($this->receptionist->id, $document->verified_by);
        $raw = DB::table('guest_documents')->value('number');
        $this->assertStringNotContainsString('1234567', $raw, 'stored encrypted');
        $this->assertSame(GuestDocument::hashNumber('ab1234567'), $document->number_hash, 'spaces and case do not matter');

        $log = ActivityLog::query()->where('event', 'guest.document_added')->sole();
        $this->assertSame(['type' => 'passport', 'last4' => '4567', 'country' => 'TZ', 'verified' => true], $log->properties);
        $this->assertStringNotContainsString('1234567', (string) json_encode(ActivityLog::query()->get()->toArray()));
    }

    public function test_the_profile_shows_masked_numbers_and_revealing_one_is_logged(): void
    {
        $guest = $this->guest();
        $document = app(GuestDocumentService::class)->add($guest, DocumentType::Passport, 'XY9876543', 'KE', null, false, $this->receptionist);

        $page = $this->get("/admin/guests/{$guest->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Guests/Show')
            ->where('documents.0.masked', '•••• 6543')
            ->where('can.reveal', true));
        $this->assertStringNotContainsString('9876543', $page->getContent());

        $this->postJson("/admin/guests/{$guest->id}/documents/{$document->id}/reveal")
            ->assertOk()
            ->assertExactJson(['number' => 'XY9876543'])
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertTrue(ActivityLog::query()->where('event', 'guest.document_viewed')->where('user_id', $this->receptionist->id)->exists());

        $this->actingAsStaff(Role::Accountant, [], $this->receptionist->hotel);
        $this->get("/admin/guests/{$guest->id}")->assertOk()->assertInertia(fn (Assert $page) => $page->where('can.reveal', false));
        $this->postJson("/admin/guests/{$guest->id}/documents/{$document->id}/reveal")->assertForbidden();
    }

    public function test_a_document_is_only_reachable_through_its_own_guest(): void
    {
        $owner = $this->guest();
        $other = $this->guest();
        $document = app(GuestDocumentService::class)->add($owner, DocumentType::NationalId, '19900504-12345', 'TZ', null, false, $this->receptionist);

        $this->postJson("/admin/guests/{$other->id}/documents/{$document->id}/reveal")->assertNotFound();
        $this->patch("/admin/guests/{$other->id}/documents/{$document->id}/verify")->assertNotFound();

        $this->patch("/admin/guests/{$owner->id}/documents/{$document->id}/verify")->assertSessionHas('success');
        $this->assertNotNull($document->fresh()->verified_at);
    }

    public function test_search_finds_active_guests_by_name_email_or_phone(): void
    {
        $amina = $this->guest(['first_name' => 'Amina', 'last_name' => 'Juma', 'email' => 'amina@example.com', 'phone' => '+255 712 000 111']);
        $this->guest(['first_name' => 'Baraka', 'last_name' => 'Ally', 'email' => 'baraka@example.com', 'phone' => '+255 755 222 333']);
        $this->guest(['first_name' => 'Amina', 'last_name' => 'Merged', 'merged_into_guest_id' => $amina->id]);

        $names = fn (string $q): array => collect($this->getJson('/admin/guests/search?q='.urlencode($q))->assertOk()->json('guests'))->pluck('name')->all();

        $this->assertSame(['Amina Juma'], $names('amina'));
        $this->assertSame(['Baraka Ally'], $names('BARAKA@EXAMPLE'));
        $this->assertSame(['Amina Juma'], $names('0712 000'));
        $this->assertSame([], $names('a'));
        $this->assertSame([], $names('%'));
    }

    public function test_duplicates_are_found_and_merged(): void
    {
        $manager = $this->actingAsStaff(Role::Manager, [], $this->receptionist->hotel);
        $kept = $this->guest(['first_name' => 'Amina', 'email' => 'amina@example.com', 'phone' => '0712 345 678', 'date_of_birth' => null]);
        $byEmail = $this->guest(['email' => 'AMINA@example.com', 'phone' => null, 'date_of_birth' => '1990-05-04']);
        $byPhone = $this->guest(['email' => null, 'phone' => '0712-345-678']);
        $byDocument = $this->guest(['email' => null, 'phone' => null]);
        $service = app(GuestDocumentService::class);
        $service->add($kept, DocumentType::Passport, 'AB1234567', 'TZ', null, true, $manager);
        $service->add($byDocument, DocumentType::Passport, 'ab-1234567', 'TZ', null, false, $manager);
        $booking = Booking::factory()->for($byEmail)->create();

        $this->get("/admin/guests/{$kept->id}")->assertInertia(fn (Assert $page) => $page
            ->where('duplicates', fn ($duplicates): bool => collect($duplicates)->sortBy('id')->mapWithKeys(fn ($d) => [$d['id'] => $d['reasons']])->all() === [
                $byEmail->id => ['email'], $byPhone->id => ['phone'], $byDocument->id => ['document'],
            ]));

        $this->from("/admin/guests/{$kept->id}")->post("/admin/guests/{$kept->id}/merge", ['duplicate_id' => $byEmail->id])->assertSessionHas('success');

        $this->assertSame($kept->id, $booking->fresh()->guest_id);
        $this->assertSame($kept->id, $byEmail->fresh()->merged_into_guest_id);
        $this->assertSame('1990-05-04', $kept->fresh()->date_of_birth->toDateString(), 'missing details are taken over');
        $this->assertTrue(ActivityLog::query()->where('event', 'guest.merged')->where('subject_id', $kept->id)->exists());

        $this->from("/admin/guests/{$kept->id}")->post("/admin/guests/{$kept->id}/merge", ['duplicate_id' => $byEmail->id])->assertSessionHasErrors('duplicate_id');

        $this->actingAs($this->receptionist);
        $this->post("/admin/guests/{$kept->id}/merge", ['duplicate_id' => $byPhone->id])->assertForbidden();
    }

    public function test_guests_are_validated(): void
    {
        $base = ['first_name' => 'A', 'last_name' => 'B'];

        foreach (['email' => ['email' => 'nope'], 'nationality' => ['nationality' => 'XX'], 'phone' => ['phone' => 'call me'], 'date_of_birth' => ['date_of_birth' => '2999-01-01'], 'last_name' => ['last_name' => '  ']] as $field => $override) {
            $this->from('/admin/guests/create')->post('/admin/guests', [...$base, ...$override])->assertSessionHasErrors($field);
        }

        $this->from('/admin/guests/create')->post('/admin/guests', [...$base, 'document' => ['type' => 'passport', 'number' => '<script>']])->assertSessionHasErrors('document.number');
        $this->assertSame(0, Guest::query()->count());
    }

    public function test_roles_and_hotels_are_kept_apart(): void
    {
        $guest = $this->guest();
        $foreign = $this->inAnotherHotel(fn (Hotel $hotel) => Guest::factory()->for($hotel)->create());

        $this->get("/admin/guests/{$foreign->id}")->assertNotFound();
        $this->get('/admin/guests')->assertOk()->assertInertia(fn (Assert $page) => $page->has('guests.data', 1));

        $this->actingAsStaff(Role::Accountant, [], $this->receptionist->hotel);
        $this->get('/admin/guests')->assertOk();
        $this->get("/admin/guests/{$guest->id}")->assertOk();
        $this->get('/admin/guests/create')->assertForbidden();
        $this->put("/admin/guests/{$guest->id}", ['first_name' => 'X', 'last_name' => 'Y'])->assertForbidden();

        $this->actingAsStaff(Role::Housekeeping, [], $this->receptionist->hotel);
        $this->get('/admin/guests')->assertForbidden();
    }
}
