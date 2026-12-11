<?php

namespace Tests\Feature;

use HighEpsilon\Platform\Jobs\ScanStoredFile;
use HighEpsilon\Platform\Testing\FoundationFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use Tests\WebsiteRoundTrip;

class FileSharingTest extends TestCase
{
    use FoundationFixtures, RefreshDatabase, WebsiteRoundTrip;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Queue::fake();
        Notification::fake();
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('brief.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
    }

    private function clean(): void
    {
        DB::table('stored_files')->update(['scan_status' => 'clean']);
    }

    public function test_upload_is_private_until_scanned_and_retry_is_not_duplicated(): void
    {
        $client = $this->account('client');
        $key = (string) Str::uuid();
        $this->actingAs($client)->post('/files', ['file' => $this->pdf(), 'upload_key' => $key])->assertRedirect();
        $this->actingAs($client)->post('/files', ['file' => $this->pdf(), 'upload_key' => $key])->assertRedirect();
        $this->assertDatabaseCount('stored_files', 1);
        Queue::assertPushed(ScanStoredFile::class);
        $id = DB::table('stored_files')->value('id');
        $this->actingAs($client)->get("/files/$id")->assertConflict();
        $this->clean();
        $this->actingAs($client)->get("/files/$id")->assertOk();
        $this->actingAs($this->account('client'))->get("/files/$id")->assertNotFound();
        $this->assertDatabaseHas('audit_events', ['action' => 'file.downloaded', 'subject_id' => (string) $id]);
        $this->actingAs($client)->post('/files', ['file' => UploadedFile::fake()->create('run.exe', 5, 'application/octet-stream')])->assertSessionHasErrors('file');
    }

    public function test_case_file_share_and_revocation(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        $client = $this->account('client');
        $case = $this->caseFor($practice, $this->clientRecord($practice, $client), [$owner]);
        $otherCase = $this->caseFor($practice, $this->clientRecord($practice), [$owner]);
        $this->actingAs($owner)->post("/practices/$practice/cases/$case/files", ['file' => $this->pdf()])->assertRedirect();
        $file = DB::table('stored_files')->value('id');
        $this->actingAs($client)->get("/files/$file")->assertNotFound();
        $this->actingAs($owner)->post("/practices/$practice/cases/$case/files/$file/share", ['confirm_recipient' => '1'])->assertConflict();
        $this->clean();
        $this->actingAs($owner)->post("/practices/$practice/cases/$otherCase/files/$file/share", ['confirm_recipient' => '1'])->assertStatus(409);
        $this->actingAs($owner)->post("/practices/$practice/cases/$case/files/$file/share", ['confirm_recipient' => '1'])->assertRedirect();
        $this->actingAs($client)->get("/files/$file")->assertOk();
        $this->actingAs($client)->get('/files')->assertOk()->assertSee('brief.pdf');
        $this->actingAs($this->account('client'))->get("/files/$file")->assertNotFound();

        $share = DB::table('file_shares')->value('id');
        $this->actingAs($owner)->post("/practices/$practice/file-shares/$share/revoke")->assertRedirect();
        $this->actingAs($client)->get("/files/$file")->assertNotFound();
    }

    public function test_case_files_follow_assignment_and_tenant(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        $junior = $this->member($practice, 'junior_lawyer');
        $case = $this->caseFor($practice, $this->clientRecord($practice), [$owner]);
        $this->actingAs($owner)->post("/practices/$practice/cases/$case/files", ['file' => $this->pdf()]);
        $this->clean();
        $file = DB::table('stored_files')->value('id');
        $this->actingAs($junior)->get("/files/$file")->assertNotFound();
        $this->actingAs($junior)->get("/practices/$practice/files")->assertOk()->assertDontSee('brief.pdf');
        $other = $this->approvedLawyer();
        $this->practiceFor($other);
        $this->actingAs($other)->get("/files/$file")->assertNotFound();
        $this->actingAs($junior)->post("/files/$file/delete")->assertNotFound();
        $this->actingAs($owner)->post("/files/$file/delete")->assertRedirect();
        $this->actingAs($owner)->get("/files/$file")->assertNotFound();
    }

    public function test_client_submission_is_limited_to_confirmed_practice_and_withdrawable(): void
    {
        $owner = $this->approvedLawyer();
        $practice = $this->practiceFor($owner);
        $client = $this->account('client');
        $record = $this->clientRecord($practice, $client);
        $this->caseFor($practice, $record, [$owner]);
        $unlinked = $this->clientRecord($practice);
        $this->actingAs($client)->post('/files', ['file' => $this->pdf()]);
        $this->clean();
        $file = DB::table('stored_files')->value('id');
        $this->actingAs($owner)->get("/files/$file")->assertNotFound();
        $this->actingAs($client)->post("/files/$file/submit", ['practice_client_id' => $unlinked, 'confirm_recipient' => '1'])->assertNotFound();
        $this->actingAs($client)->post("/files/$file/submit", ['practice_client_id' => $record, 'confirm_recipient' => '1'])->assertRedirect();
        $this->actingAs($owner)->get("/files/$file")->assertOk();
        $this->actingAs($owner)->get("/practices/$practice/files")->assertOk()->assertSee('brief.pdf');
        $share = DB::table('file_shares')->value('id');
        $this->actingAs($client)->post("/file-shares/$share/withdraw")->assertRedirect();
        $this->actingAs($owner)->get("/files/$file")->assertNotFound();
    }

    public function test_lawyer_capture_records_device_reported_details_and_clients_cannot_claim_them(): void
    {
        $lawyer = $this->approvedLawyer();
        $photo = UploadedFile::fake()->image('site.jpg');
        $this->actingAs($lawyer)->post('/files', ['file' => $photo, 'capture_source' => 'gps_photo', 'captured_at' => '2026-12-09T10:00:00+05:30',
            'latitude' => 28.6139, 'longitude' => 77.209, 'accuracy_m' => 12.4])->assertRedirect();
        $row = DB::table('stored_files')->first();
        $this->assertSame('gps_photo', $row->source);
        $meta = json_decode($row->capture_meta, true);
        $this->assertSame(28.6139, $meta['latitude']);
        $this->assertSame('2026-12-09T04:30:00+00:00', $meta['device_captured_at']);
        $this->assertTrue($meta['device_reported']);

        $this->actingAs($lawyer)->post('/files', ['file' => $photo, 'capture_source' => 'gps_photo'])->assertSessionHasErrors(['latitude', 'longitude', 'accuracy_m']);
        $this->actingAs($lawyer)->post('/files', ['file' => $this->pdf(), 'capture_source' => 'scan'])->assertRedirect();
        $this->assertSame(2, DB::table('stored_files')->count());

        $client = $this->account('client');
        $this->actingAs($client)->post('/files', ['file' => $this->pdf(), 'capture_source' => 'scan'])->assertForbidden();
        $this->assertSame(2, DB::table('stored_files')->count());
    }
}
